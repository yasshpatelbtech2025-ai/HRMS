<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The old Invoice section is gone: page access the director gave on it carries to Finance › Invoice (when not set there already). */
    public function up(): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $permissions = json_decode((string) $user->permissions, true) ?: [];
            if (! array_key_exists('invoice.index', $permissions)) {
                continue;
            }
            $permissions['finance.index'] ??= $permissions['invoice.index'];
            unset($permissions['invoice.index']);
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode($permissions)]);
        }
    }

    public function down(): void {}
};
