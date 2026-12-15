<?php

use App\Models\FormDelegation;
use App\Models\FormMenu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('form_delegations') || !Schema::hasTable('form_menus')) {
            return;
        }

        $hppMenu = FormMenu::where('code', FormMenu::CODE_HPP1)->first();
        if (!$hppMenu) {
            return;
        }

        $delegations = FormDelegation::with([
            'delegator.division',
            'delegator.department',
            'delegator.position',
            'delegator.roles',
            'delegator.permissions',
        ])->where('form_menu_id', $hppMenu->id)->get();

        foreach ($delegations as $delegation) {
            $delegator = $delegation->delegator;
            if (!$delegator || !$delegator->canAccessHpp()) {
                $delegation->delete();
            }
        }
    }

    public function down(): void
    {
        // Intentional one-way cleanup of inadvertent HPP 1 delegations for non-eligible users.
    }
};
