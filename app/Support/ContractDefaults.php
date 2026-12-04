<?php

namespace App\Support;

/**
 * The "standard format" of a rental contract: the starting terms and house rules every landlord
 * gets before they write their own, the choices for "who pays for repairs", and small helpers
 * to turn a textarea (one item per line) into a list and back.
 */
class ContractDefaults
{
    /** Who pays for repairs and damages: key saved in the database => label in the dropdown. */
    public const REPAIRS = [
        'landlord' => 'Landlord handles property repairs; tenant pays only for tenant-caused damage',
        'tenant' => 'Tenant handles agreed minor routine maintenance; landlord retains major property repairs',
        'shared' => 'Shared according to the responsibilities and conditions written below',
    ];

    /** The sentence printed on the contract for each choice above. */
    public const REPAIRS_SENTENCES = [
        'landlord' => 'The landlord handles ordinary property repairs and building-related defects. The tenant may be charged only for reasonable, documented damage attributable to the tenant, occupants, or guests, as further described below.',
        'tenant' => 'The tenant handles only the minor routine maintenance specifically described below. The landlord remains responsible for structural defects and major building systems, unless the damage is attributable to the tenant, occupants, or guests.',
        'shared' => 'The landlord and tenant are responsible for the specific repair and maintenance items assigned to them below. Tenant-caused damage is assessed separately and must be documented.',
    ];

    public const DEFAULT_REPAIRS = 'landlord';

    /** Detailed repair, damage, and inspection clauses stored with each contract snapshot. */
    public const REPAIR_TERMS = [
        'property_condition' => [
            'The room, fixtures, and any listed furniture or appliances must be inspected by both parties before move-in.',
            'Existing defects, stains, cracks, leaks, or non-working items must be written down and photographed before the tenant takes possession.',
            'The move-in condition record forms part of this agreement and must be used when assessing the condition at move-out.',
        ],
        'landlord_responsibilities' => [
            'The landlord is responsible for structural defects and ordinary repairs to the roof, walls, ceilings, doors, windows, and built-in plumbing or electrical systems, unless the damage was caused by the tenant or the tenant\'s guests.',
            'The landlord is responsible for repairs arising from ordinary wear and tear, age, or defects that were not caused by the tenant.',
            'The landlord must arrange qualified personnel for electrical, structural, and other work that requires a qualified service provider.',
        ],
        'tenant_responsibilities' => [
            'The tenant must keep the room reasonably clean and use fixtures, appliances, furniture, plumbing, and electrical outlets properly.',
            'The tenant must promptly report leaks, electrical faults, pests, breakages, and other conditions that may worsen if left unattended.',
            'The tenant must not attempt major repairs, alter wiring or plumbing, or hire a repair provider at the landlord\'s expense without prior approval, except for reasonable emergency action needed to prevent immediate harm.',
        ],
        'damage_liability' => [
            'The tenant may be charged for reasonable, documented repair or replacement costs when damage is caused by the tenant, an occupant, or the tenant\'s guest through negligence, misuse, or intentional acts.',
            'The tenant is not responsible for ordinary wear and tear, pre-existing defects recorded at move-in, or damage not attributable to the tenant.',
            'Before charging the tenant, the landlord must identify the damage, explain the basis for tenant responsibility, and provide available photographs, receipts, quotations, or an itemized cost breakdown.',
            'Where repair is sufficient, the tenant must not automatically be charged the full replacement cost of the item.',
        ],
        'repair_reporting' => [
            'The tenant must submit repair requests through the Maintenance section of RSYNC and include a clear description, the location of the issue, and photographs or video when available.',
            'The landlord must acknowledge and assess reported issues within a reasonable time, giving priority to conditions that threaten safety or may cause further property damage.',
            'For emergencies involving immediate danger, fire, major flooding, or an electrical hazard, the tenant must first take reasonable steps to protect people and promptly contact the landlord or emergency services as appropriate.',
            'The landlord must inform the tenant of the proposed repair, expected access, and any charge being considered before non-emergency chargeable work is undertaken.',
        ],
        'move_out_inspection' => [
            'At move-out, the landlord and tenant should inspect the room together and compare its condition with the move-in condition record.',
            'Any proposed deduction for damage must be itemized and supported by reasonable documentation of the damage and its repair or replacement cost.',
            'The tenant must return all keys and included items and remove personal belongings by the agreed turnover date.',
        ],
    ];

    /** Limits for the terms and house-rules boxes (checked when saving). */
    public const MAX_LINES = 30;

    public const MAX_CHARS = 5000;

    public const TERMS = [
        'Rent is paid in advance on or before the same day of each month as the start date. Payments are recorded in RSYNC and confirmed by the landlord or admin.',
        'The room may only be used as a residence by the tenant. The number of occupants must not go over the maximum stated above.',
        'The tenant keeps the room clean and in good condition and pays for damage caused by the tenant or their guests, except normal wear and tear.',
        'Repairs are requested through the Maintenance section of RSYNC. The landlord attends to them within a reasonable time.',
        'The tenant may not sublet the room or transfer this agreement without the landlord\'s written consent.',
        'Either party who wants to end the agreement before the end date gives at least 30 days\' written notice.',
        'On leaving, the tenant returns all keys and leaves the room in the condition it was received.',
    ];

    public const HOUSE_RULES = [
        'Quiet hours are from 10:00 PM to 6:00 AM. Be considerate of other boarders.',
        'Visitors are received only in common areas and must leave by 9:00 PM unless the landlord agrees otherwise.',
        'Smoking, illegal drugs, gambling and weapons are not allowed on the premises.',
        'Cooking is allowed only in designated areas. Unplug appliances when not in use and follow fire safety rules.',
        'Save water and electricity. Report leaks and electrical problems right away.',
        'Throw away garbage properly and follow the barangay\'s waste segregation schedule.',
    ];

    /** The standard set of contract terms (no deposit, advance or utilities note). */
    public static function terms(): array
    {
        return [
            'repairs_policy' => self::DEFAULT_REPAIRS,
            'deposit' => null,
            'advance_months' => null,
            'utilities_note' => null,
            'terms' => self::TERMS,
            'house_rules' => self::HOUSE_RULES,
            'repair_terms' => self::REPAIR_TERMS,
        ];
    }

    /** Sentence for a repairs key; unknown keys fall back to the standard one. */
    public static function repairsSentence(?string $key): string
    {
        return self::REPAIRS_SENTENCES[$key] ?? self::REPAIRS_SENTENCES[self::DEFAULT_REPAIRS];
    }

    /** Textarea → list: one item per line, each trimmed, blank lines removed. */
    public static function toLines(?string $text): array
    {
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text));

        return array_values(array_filter($lines, fn ($line) => $line !== ''));
    }

    /** List → textarea text (one item per line). */
    public static function toText(?array $lines): string
    {
        return implode("\n", $lines ?? []);
    }
}
