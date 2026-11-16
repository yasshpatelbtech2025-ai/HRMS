<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Bank Transfer moved from Payroll to Finance: page access the director set, and menu hiding, follow it. */
    public function up(): void
    {
        $this->rename('payroll.bank', 'finance.bank');
    }

    public function down(): void
    {
        $this->rename('finance.bank', 'payroll.bank');
    }

    private function rename(string $from, string $to): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $permissions = json_decode((string) $user->permissions, true) ?: [];
            if (array_key_exists($from, $permissions)) {
                $permissions[$to] = $permissions[$from];
                unset($permissions[$from]);
                DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode($permissions)]);
            }
        }

        $hidden = DB::table('app_settings')->where('key', 'menu.hidden')->value('value');
        if ($hidden !== null) {
            $list = array_values(array_unique(array_map(fn ($r) => $r === $from ? $to : $r, json_decode((string) $hidden, true) ?: [])));
            DB::table('app_settings')->where('key', 'menu.hidden')->update(['value' => json_encode($list)]);
            Cache::forget('app-settings:menu.hidden');
        }
    }
};
