@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css', 'js' => 'resources/js/landlord-applicants.js'])

@section('title', 'Applicants · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])
@endsection

{{-- The same actions as the Applicants window of each room on the dashboard (same addresses and checks). --}}
@section('body_attrs')
data-url-verify="{{ route('landlord.applications.verify') }}"
data-url-reject="{{ route('landlord.applications.reject') }}"
data-url-assign="{{ route('landlord.tenants.assign') }}"
@endsection

@section('content')
<nav>
    <span>RS<em>Y</em>NC</span>
    <div class="nav-actions">
        <a href="{{ route('landlord.dashboard') }}">Dashboard</a>
        <a href="{{ route('account') }}">Account</a>
        <a href="{{ route('landlord.applicants') }}" aria-current="page">Applicants</a>
        <a href="{{ route('landlord.tenants') }}">Tenants</a>
        <a href="{{ route('landlord.contract') }}">Contract</a>
        <a href="{{ route('landlord.maintenance') }}">Maintenance</a>
        <a href="{{ route('logout') }}">Logout</a>
    </div>
</nav>
@include('partials.verify-banner')

<div class="wrap">
    <div class="top-bar">
        <h1>Applicants</h1>
        <span class="t-count">{{ $rows->count() }} application{{ $rows->count() === 1 ? '' : 's' }}@if ($waiting) · {{ $waiting }} waiting for your answer @endif</span>
    </div>
    <p class="ap-help">Everyone who applied to one of your rooms, newest first. <b>Verify</b> the people you accept, then <b>Assign to room</b> to start their contract.</p>

    <div class="tbl-wrap">
    <table class="ap-table">
        <thead><tr><th>Applicant</th><th>Room</th><th>Applied</th><th>Status</th><th>What you can do</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            @php $a = $r->app; @endphp
            <tr data-application="{{ $a->application_id }}">
                <td>
                    <div class="t-person">
                        @include('partials.avatar', ['u' => $a->user, 'size' => 40])
                        <div>
                            <strong>{{ $a->user?->name ?: 'No name yet' }}</strong>
                            <div class="t-sub">{{ $a->user?->email }}</div>
                        </div>
                    </div>
                </td>
                <td>{{ $a->room?->room_name }}</td>
                <td>{{ $a->applied_at?->format('M j, Y') ?? '—' }}</td>
                <td>
                    <span class="badge {{ ['Verified' => 'badge-av', 'Rejected' => 'badge-oc'][$a->status] ?? 'badge-wait' }}">{{ $a->status === 'Pending' ? 'Waiting' : $a->status }}</span>
                </td>
                <td class="ap-actions">
                    @if ($a->status === 'Pending')
                        <button type="button" class="btn btn-green" data-verify data-app="{{ $a->application_id }}" data-room="{{ $a->room_id }}" data-user="{{ $a->user_id }}">Verify</button>
                        <button type="button" class="btn btn-red" data-reject data-app="{{ $a->application_id }}" data-room="{{ $a->room_id }}">Reject</button>
                    @elseif ($r->can_assign)
                        <button type="button" class="btn btn-dark" data-assign data-room="{{ $a->room_id }}" data-user="{{ $a->user_id }}" data-who="{{ $a->user?->name }}" data-room-name="{{ $a->room?->room_name }}">Assign to room</button>
                    @elseif ($r->reason)
                        <span class="t-sub">{{ $r->reason }}</span>
                    @else
                        <span class="t-sub">No action needed</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="t-empty">No applications yet. When someone presses Apply on one of your rooms, they appear here.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>

{{-- Assign to room: contract dates, then the same request as "Assign" on the dashboard. --}}
<div class="modal" id="assignModal" role="dialog" aria-modal="true" aria-labelledby="assign-title">
<div class="modal-box">
    <button type="button" class="close-x" data-close aria-label="Close">✕</button>
    <h3 id="assign-title">Assign to room</h3>
    <p class="ap-who" id="assign-who"></p>
    <div class="row2">
        <div class="field"><label for="as_start">Contract start</label><input type="date" id="as_start"></div>
        <div class="field"><label for="as_end">Contract end</label><input type="date" id="as_end"></div>
    </div>
    <div class="modal-foot">
        <button type="button" class="btn btn-ghost" data-close>Cancel</button>
        <button type="button" class="btn btn-dark" id="as_go">Assign</button>
    </div>
</div>
</div>
@endsection
