<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rebrand from Cane & Cotton Laundry to Cheedz Laundry Shop.
 *
 * Only values still on the old brand are touched, so a name or colour an
 * owner has since set by hand is left alone. A logo uploaded under the old
 * name is unlinked (the file stays on disk) so the new default mark shows.
 */
return new class extends Migration
{
    private const OLD_NAMES = ['Cane & Cotton Laundry', 'Canes & Cottons Laundry', 'Cane and Cotton Laundry'];

    private const OLD_COLOR = '#A07148';

    public function up(): void
    {
        $oldBrandRows = DB::table('system_settings')
            ->whereIn('business_name', self::OLD_NAMES)
            ->pluck('id');

        DB::table('system_settings')
            ->whereIn('id', $oldBrandRows)
            ->update([
                'business_name' => 'Cheedz Laundry Shop',
                'business_logo' => null,
                'updated_at' => now(),
            ]);

        // The previous brand's contact links must not show on the new site.
        DB::table('system_settings')
            ->where('business_email', 'like', '%canencotton%')
            ->update(['business_email' => null, 'updated_at' => now()]);

        DB::table('system_settings')
            ->where('facebook_url', 'like', '%canencotton%')
            ->update(['facebook_url' => null, 'updated_at' => now()]);

        DB::table('system_settings')
            ->whereRaw('UPPER(primary_color) = ?', [self::OLD_COLOR])
            ->update([
                'primary_color' => '#0875B8',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('system_settings')
            ->where('business_name', 'Cheedz Laundry Shop')
            ->update(['business_name' => self::OLD_NAMES[0]]);

        DB::table('system_settings')
            ->where('primary_color', '#0875B8')
            ->update(['primary_color' => self::OLD_COLOR]);
    }
};
