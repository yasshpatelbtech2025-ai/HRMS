<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use App\Support\Menu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Settings › Menu (admins): which sections and pages appear on the main menu, for everyone.
 */
class MenuSettingController extends Controller
{
    public function index(): View
    {
        return view('configs.menu', ['items' => Menu::items(), 'hidden' => Menu::hidden()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['show' => ['nullable', 'array'], 'show.*' => ['string']]);
        $shown = (array) $request->input('show', []);

        $hidden = [];
        foreach (Menu::items() as $section => $item) {
            if ($section === Menu::ALWAYS) {
                continue;
            }
            if (! in_array("{$section}.section", $shown, true)) {
                $hidden[] = "{$section}.section";
            }
            foreach (array_keys($item['tabs']) as $route) {
                if (! in_array($route, $shown, true)) {
                    $hidden[] = $route;
                }
            }
        }
        Menu::hide($hidden);
        Activity::record('updated', description: 'Menu: '.(count($hidden) ? count($hidden).' item(s) hidden' : 'everything shown'));

        return back()->with('status', __('Menu saved.'));
    }
}
