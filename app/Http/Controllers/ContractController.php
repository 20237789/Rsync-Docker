<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\AdminTenantController;
use App\Models\Tenancy;
use App\Models\Room;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Printable rental agreement for one contract (one row of `tenants`).
 * Built from the data in the app (the terms are the ones the landlord set, see Tenancy::contractTerms()); the browser's "Print / Save as PDF" turns it into a PDF.
 * The tenant can also accept ("I agree") their contract here.
 */
class ContractController extends Controller
{
    /** GET /contracts/{tenancy}: only the tenant, the landlord who owns the room, and admins. */
    public function show(Request $request, Tenancy $tenancy): View
    {
        $tenancy->load(['user', 'room.owner']);
        $viewer = $request->user();

        $isTenant = (int) $tenancy->user_id === (int) $viewer->user_id;
        $isLandlord = $viewer->isOwner()
            && $tenancy->room
            && (int) $tenancy->room->owner_id === (int) $viewer->user_id;
        $allowed = $viewer->role === 'admin' || $isTenant || $isLandlord;
        abort_unless($allowed, 403);

        // The tenant opened their contract: notices about it on the dashboard count as read.
        // One UPDATE for all of them (was one per notice).
        if ($isTenant) {
            $ids = $viewer->unreadNotifications
                ->filter(fn ($n) => (int) ($n->data['tenancy_id'] ?? 0) === (int) $tenancy->tenant_id)
                ->modelKeys();
            if ($ids) {
                $viewer->unreadNotifications()->whereKey($ids)->update(['read_at' => now()]);
            }
        }

        $start = $tenancy->start_date;
        $end = $tenancy->end_date;

        $msg = $request->session()->pull('msg');   // after "Accept contract"
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('contracts.show', [
            'contract' => $tenancy,
            'terms' => $tenancy->contractTerms(),   // saved copy, or the landlord's template for older contracts
            'code' => AdminTenantController::code($tenancy->tenant_id),
            'tenant' => $tenancy->user,
            'room' => $tenancy->room,
            'landlord' => $tenancy->room?->owner,
            'months' => $start && $end ? max(1, (int) round($start->floatDiffInMonths($end))) : null,
            'backRoute' => $viewer->homeRoute(),
            // Only the tenant of this contract can accept it, and only while it is Active.
            'canAccept' => $isTenant && $viewer->role === 'tenant' && $tenancy->status === 'Active' && ! $tenancy->isAccepted(),
            'terminationParty' => $isTenant && $viewer->role === 'tenant' ? 'tenant' : ($isLandlord ? 'landlord' : null),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /contracts/{tenancy}/accept — the tenant ticks "I have read and agree" and accepts. */
    public function accept(Request $request, Tenancy $tenancy): RedirectResponse
    {
        abort_unless((int) $tenancy->user_id === (int) $request->user()->user_id, 403);

        $back = redirect()->route('contracts.show', $tenancy->tenant_id);

        if ($tenancy->status !== 'Active') {
            return $back->with('msg', 'err:Only current (Active) contracts can be accepted.');
        }
        if ($tenancy->isAccepted()) {
            return $back->with('msg', 'You already accepted this contract.');
        }

        $request->validate(
            ['agree' => ['accepted']],
            ['agree.accepted' => 'Please tick "I have read and agree to this contract" first.'],
        );

        $tenancy->update(['accepted_at' => now(), 'accepted_ip' => $request->ip()]);

        return $back->with('msg', 'Thank you. You accepted this contract.');
    }

    /**
     * POST /contracts/{tenancy}/termination-confirmation.
     * The tenant and the room's landlord must each confirm this exact contract.
     */
    public function confirmTermination(Request $request, Tenancy $tenancy): RedirectResponse
    {
        $viewer = $request->user();
        $tenancy->loadMissing('room');

        $isTenant = (int) $tenancy->user_id === (int) $viewer->user_id
            && $viewer->role === 'tenant';
        $isLandlord = $viewer->isOwner()
            && $tenancy->room
            && (int) $tenancy->room->owner_id === (int) $viewer->user_id;

        abort_unless($isTenant || $isLandlord, 403);

        $back = redirect()->route('contracts.show', $tenancy->tenant_id);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $terminated = DB::transaction(function () use ($tenancy, $isTenant, $data) {
            /** Lock this individual contract so simultaneous confirmations cannot terminate it twice. */
            $contract = Tenancy::whereKey($tenancy->tenant_id)->lockForUpdate()->firstOrFail();

            if ($contract->status !== 'Active' || ! $contract->isAccepted()) {
                return false;
            }

            $now = now();
            $fields = [];
            if ($isTenant) {
                if ($contract->tenant_termination_confirmed_at) {
                    return false;
                }
                $fields['tenant_termination_confirmed_at'] = $now;
            } else {
                if ($contract->landlord_termination_confirmed_at) {
                    return false;
                }
                $fields['landlord_termination_confirmed_at'] = $now;
            }

            if (! $contract->termination_reason && filled($data['reason'] ?? null)) {
                $fields['termination_reason'] = trim($data['reason']);
            }

            $tenantConfirmed = $isTenant || $contract->tenant_termination_confirmed_at !== null;
            $landlordConfirmed = ! $isTenant || $contract->landlord_termination_confirmed_at !== null;

            if ($tenantConfirmed && $landlordConfirmed) {
                $today = now('Asia/Manila')->toDateString();
                $fields['status'] = 'Left';
                $fields['end_date'] = $today;
                $fields['terminated_by'] = 'both';
                $fields['terminated_at'] = $now;
                if (empty($fields['termination_reason']) && ! $contract->termination_reason) {
                    $fields['termination_reason'] = 'Mutual termination confirmed by both parties.';
                }
            }

            $contract->forceFill($fields)->save();

            return $tenantConfirmed && $landlordConfirmed;
        });

        $contract = $tenancy->fresh();
        if ($terminated) {
            $remaining = Tenancy::where('room_id', $contract->room_id)
                ->where('status', 'Active')->count();
            Room::whereKey($contract->room_id)
                ->update(['status' => $remaining > 0 ? 'Occupied' : 'Available']);
            \App\Support\RoomFilters::forgetListed();

            return $back->with('msg', 'Both parties confirmed. This contract is now formally terminated.');
        }

        if ($isTenant) {
            return $back->with('msg', 'Your confirmation was recorded. The contract will remain active until the landlord also confirms.');
        }

        return $back->with('msg', 'Your confirmation was recorded. The contract will remain active until the tenant also confirms.');
    }

}
