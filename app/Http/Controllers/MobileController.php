<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/** The phone web. Pages are shells: public/js/field.js fills them from /api/v1/field. */
class MobileController extends Controller
{
    public function login(): View
    {
        return view('mobile.login');
    }

    public function home(): View
    {
        return view('mobile.home');
    }

    public function projects(): View
    {
        return view('mobile.projects.index');
    }

    public function projectShow(int $id): View
    {
        return view('mobile.projects.show', ['id' => $id]);
    }

    public function tasks(): View
    {
        return view('mobile.tasks');
    }

    public function report(): View
    {
        return view('mobile.forms');
    }

    public function reports(): View
    {
        return view('mobile.modules.diaries');
    }

    public function attendance(): View
    {
        return view('mobile.modules.attendance');
    }

    public function materials(): View
    {
        return view('mobile.modules.materials');
    }

    public function safety(): View
    {
        return view('mobile.modules.safety');
    }

    public function notifications(): View
    {
        return view('mobile.notifications');
    }

    public function profile(): View
    {
        return view('mobile.profile');
    }
}
