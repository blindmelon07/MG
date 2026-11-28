<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveScreenSaverSlideRequest;
use App\Models\ScreenSaverSlide;
use App\Models\Setting;
use App\Support\ScreenSaver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ScreenSaverController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/screen-saver/index', [
            'slides' => ScreenSaverSlide::orderBy('sort_order')->orderBy('id')->get(),
            'settings' => ScreenSaver::current(),
        ]);
    }

    public function store(SaveScreenSaverSlideRequest $request): RedirectResponse
    {
        $slide = new ScreenSaverSlide($request->slide());

        if ($request->hasFile('image')) {
            $slide->image_path = $request->file('image')->store('screen-saver', 'public');
        }

        $slide->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Slide added.')]);

        return to_route('admin.screen-saver-slides.index');
    }

    public function update(SaveScreenSaverSlideRequest $request, ScreenSaverSlide $screenSaverSlide): RedirectResponse
    {
        $screenSaverSlide->fill($request->slide());
        $old = $screenSaverSlide->image_path;

        if ($request->hasFile('image')) {
            $screenSaverSlide->image_path = $request->file('image')->store('screen-saver', 'public');
        } elseif ($request->boolean('remove_image')) {
            $screenSaverSlide->image_path = null;
        }

        $screenSaverSlide->save();

        if ($old && $old !== $screenSaverSlide->image_path) {
            Storage::disk('public')->delete($old);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Slide updated.')]);

        return to_route('admin.screen-saver-slides.index');
    }

    public function destroy(ScreenSaverSlide $screenSaverSlide): RedirectResponse
    {
        $path = $screenSaverSlide->image_path;
        $screenSaverSlide->delete();

        if ($path) {
            Storage::disk('public')->delete($path);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Slide deleted.')]);

        return to_route('admin.screen-saver-slides.index');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'idle_seconds' => ['required', 'integer', 'between:15,900'],
            'slide_seconds' => ['required', 'integer', 'between:4,60'],
        ]);

        Setting::put(ScreenSaver::SETTING, [
            'enabled' => $request->boolean('enabled'),
            'idle_seconds' => (int) $validated['idle_seconds'],
            'slide_seconds' => (int) $validated['slide_seconds'],
            'include_announcements' => $request->boolean('include_announcements'),
            'show_campus_3d' => $request->boolean('show_campus_3d'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Screen saver settings saved.')]);

        return to_route('admin.screen-saver-slides.index');
    }
}
