{{--
    Contract terms fields, shared by the landlord's Contract page and "Edit contract".
    Needs $terms (see ContractDefaults::terms()). After a failed save, old() keeps what was typed.
--}}
@use('App\Support\ContractDefaults')
@php
    $depositValue = $terms['deposit'] !== null ? (string) $terms['deposit'] : '';
    $advanceValue = $terms['advance_months'] !== null ? (string) $terms['advance_months'] : '';
@endphp

<h2>Repairs, maintenance, and damages</h2>
<p class="c-hint">Define who handles ordinary maintenance, how damage is assessed, and how both parties document the room's condition. These clauses are copied into each new contract.</p>
<div class="field">
    <label for="repairs_policy">General repair-cost arrangement</label>
    <select id="repairs_policy" name="repairs_policy" required class="{{ $errors->has('repairs_policy') ? 'is-bad' : '' }}">
        @foreach (ContractDefaults::REPAIRS as $key => $label)
            <option value="{{ $key }}" @selected(old('repairs_policy', $terms['repairs_policy']) === $key)>{{ $label }}</option>
        @endforeach
    </select>
    @error('repairs_policy')<p class="f-err">{{ $message }}</p>@enderror
</div>
@php
    $repairLabels = [
        'property_condition' => ['Property condition at move-in', 'Record existing defects, fixtures, furniture, appliances, and their condition.'],
        'landlord_responsibilities' => ['Landlord repair responsibilities', 'Examples: structural defects, ordinary wear and tear, major plumbing or electrical faults.'],
        'tenant_responsibilities' => ['Tenant maintenance responsibilities', 'Examples: cleanliness, proper use of appliances, promptly reporting leaks and faults.'],
        'damage_liability' => ['Tenant-caused damage and liability', 'Explain when the tenant may be charged, exclusions, and what evidence or cost breakdown is required.'],
        'repair_reporting' => ['Repair reporting and handling procedure', 'Explain how to report issues, attach photos, handle urgent repairs, and communicate proposed work.'],
        'move_out_inspection' => ['Move-out inspection and damage assessment', 'Explain the final inspection, comparison with move-in condition, and documentation for deductions.'],
    ];
@endphp
@foreach ($repairLabels as $key => [$heading, $hint])
    <div class="field">
        <label for="repair_terms_{{ $key }}">{{ $heading }}</label>
        <textarea id="repair_terms_{{ $key }}" name="repair_terms[{{ $key }}]" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="{{ $errors->has('repair_terms.' . $key) ? 'is-bad' : '' }}">{{ old('repair_terms.' . $key, ContractDefaults::toText($terms['repair_terms'][$key] ?? ContractDefaults::REPAIR_TERMS[$key])) }}</textarea>
        <p class="c-hint">{{ $hint }} Enter one item per line.</p>
        @error('repair_terms.' . $key)<p class="f-err">{{ $message }}</p>@enderror
    </div>
@endforeach

<h2>Deposit, advance and utilities</h2>
<div class="row3">
    <div class="field">
        <label for="deposit">Security deposit (₱, optional)</label>
        <input id="deposit" type="number" name="deposit" min="0" step="0.01" value="{{ old('deposit', $depositValue) }}" placeholder="e.g. 3500" class="{{ $errors->has('deposit') ? 'is-bad' : '' }}">
        @error('deposit')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="advance_months">Months paid in advance (optional)</label>
        <input id="advance_months" type="number" name="advance_months" min="0" max="12" step="1" value="{{ old('advance_months', $advanceValue) }}" placeholder="e.g. 1" class="{{ $errors->has('advance_months') ? 'is-bad' : '' }}">
        @error('advance_months')<p class="f-err">{{ $message }}</p>@enderror
    </div>
</div>
<div class="field">
    <label for="utilities_note">Utilities note (optional)</label>
    <input id="utilities_note" type="text" name="utilities_note" maxlength="255" value="{{ old('utilities_note', $terms['utilities_note']) }}" placeholder="e.g. Electricity is sub-metered and paid monthly." class="{{ $errors->has('utilities_note') ? 'is-bad' : '' }}">
    @error('utilities_note')<p class="f-err">{{ $message }}</p>@enderror
</div>

<h2>Terms and conditions</h2>
<div class="field">
    <label for="terms">One item per line</label>
    <textarea id="terms" name="terms" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="{{ $errors->has('terms') ? 'is-bad' : '' }}">{{ old('terms', ContractDefaults::toText($terms['terms'])) }}</textarea>
    <p class="c-hint">Up to {{ ContractDefaults::MAX_LINES }} lines. Blank lines are skipped. Each line becomes a numbered item on the contract.</p>
    @error('terms')<p class="f-err">{{ $message }}</p>@enderror
</div>

<h2>House rules</h2>
<div class="field">
    <label for="house_rules">One rule per line</label>
    <textarea id="house_rules" name="house_rules" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="{{ $errors->has('house_rules') ? 'is-bad' : '' }}">{{ old('house_rules', ContractDefaults::toText($terms['house_rules'])) }}</textarea>
    <p class="c-hint">Up to {{ ContractDefaults::MAX_LINES }} lines, for example quiet hours, visitors, curfew and cooking.</p>
    @error('house_rules')<p class="f-err">{{ $message }}</p>@enderror
</div>
