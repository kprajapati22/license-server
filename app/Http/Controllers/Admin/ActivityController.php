<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The action log: sign-ins, license, product and release changes. */
class ActivityController extends Controller
{
    /** Filter groups: the part of the action name before the dot. */
    public const GROUPS = [
        'login' => 'Sign-ins',
        '2fa' => 'Two-factor',
        'license' => 'Licenses',
        'product' => 'Products',
        'release' => 'Releases',
        'admin' => 'Admins',
    ];

    public function __invoke(Request $request): View
    {
        $group = $request->query('group');
        $group = array_key_exists((string) $group, self::GROUPS) ? $group : null;
        $q = trim((string) $request->query('q', ''));

        $actions = AdminAction::query()
            ->when($group, fn ($query) => $query->where(fn ($w) => $w->where('action', $group)->orWhere('action', 'like', $group.'.%')))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('subject', 'like', '%'.$q.'%')
                ->orWhere('actor', 'like', '%'.$q.'%')
                ->orWhere('ip', $q)))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.activity', ['actions' => $actions, 'groups' => self::GROUPS, 'group' => $group, 'q' => $q]);
    }
}
