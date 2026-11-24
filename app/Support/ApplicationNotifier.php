<?php

namespace App\Support;

use App\Models\RoomApplication;
use App\Models\User;
use App\Notifications\ApplicationNotice;

/**
 * Sends ApplicationNotice: the dashboard notice right away, the email after the response is sent
 * (so a slow mail server never makes the page wait). Each step is tried on its own; a failure is
 * written to the log and never undoes or breaks the action (same idea as ContractNotifier).
 * Call it AFTER the change is saved.
 */
class ApplicationNotifier
{
    /** To the landlord of the application's room (from the tenant). */
    public static function toLandlord(RoomApplication $app, string $kind): void
    {
        $app->loadMissing(['room.owner', 'user']);
        $landlord = $app->room?->owner;
        if (! $landlord) {
            return;
        }
        self::send($landlord, self::make($app, $kind, 'landlord', (string) ($app->user?->name ?? 'A tenant')));
    }

    /** To the tenant who applied (from the landlord). */
    public static function toTenant(RoomApplication $app, string $kind): void
    {
        $app->loadMissing(['room.owner', 'user']);
        if (! $app->user) {
            return;
        }
        self::send($app->user, self::make($app, $kind, 'tenant', (string) ($app->room?->owner?->name ?? 'The landlord')));
    }

    private static function make(RoomApplication $app, string $kind, string $for, string $from): ApplicationNotice
    {
        $viewing = in_array($kind, [ApplicationNotice::APPLIED, ApplicationNotice::VIEWING_PROPOSED, ApplicationNotice::VIEWING_CONFIRMED], true)
            ? $app->viewingWords()
            : null;
        $address = $kind === ApplicationNotice::VIEWING_CONFIRMED ? ($app->room?->address ?: null) : null;

        return new ApplicationNotice($kind, $for, (int) $app->application_id, (string) ($app->room?->room_name ?? 'the room'), $from, $viewing, $address);
    }

    public static function send(User $to, ApplicationNotice $notice): void
    {
        try {
            $to->notifyNow($notice, ['database']);
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            defer(function () use ($to, $notice) {
                try {
                    $to->notifyNow($notice, ['mail']);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
