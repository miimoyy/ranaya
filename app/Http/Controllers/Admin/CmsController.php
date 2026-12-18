<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CmsController extends Controller
{
    public function __construct(private readonly CmsService $cmsService) {}

    public function edit(): View
    {
        return view('admin.cms.edit', [
            'cmsData' => $this->cmsService->all(),
            'defaults' => $this->cmsService->defaults(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'announcement_enabled' => ['nullable', 'boolean'],
            'announcement_badge' => ['required', 'string', 'max:60'],
            'announcement_text' => ['required', 'string', 'max:220'],
            'announcement_link_text' => ['required', 'string', 'max:60'],
            'announcement_link_url' => ['required', 'string', 'max:200'],

            'site_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'remove_site_logo' => ['nullable', 'boolean'],
            'site_favicon' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg,ico', 'max:1024'],
            'remove_site_favicon' => ['nullable', 'boolean'],

            'hero_eyebrow' => ['required', 'string', 'max:100'],
            'hero_title' => ['required', 'string', 'max:120'],
            'hero_highlight' => ['required', 'string', 'max:80'],
            'hero_subtitle' => ['required', 'string', 'max:400'],
            'hero_primary_cta_text' => ['required', 'string', 'max:60'],
            'hero_primary_cta_url' => ['required', 'string', 'max:200'],
            'hero_secondary_cta_text' => ['required', 'string', 'max:60'],
            'hero_secondary_cta_url' => ['required', 'string', 'max:200'],
            'hero_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'remove_hero_image' => ['nullable', 'boolean'],

            'hero_card_eyebrow' => ['required', 'string', 'max:60'],
            'hero_card_title' => ['required', 'string', 'max:120'],
            'hero_card_desc' => ['required', 'string', 'max:300'],
            'hero_step_1_label' => ['required', 'string', 'max:40'],
            'hero_step_1_value' => ['required', 'string', 'max:40'],
            'hero_step_2_label' => ['required', 'string', 'max:40'],
            'hero_step_2_value' => ['required', 'string', 'max:40'],
            'hero_step_3_label' => ['required', 'string', 'max:40'],
            'hero_step_3_value' => ['required', 'string', 'max:40'],

            'hero_floating_title' => ['required', 'string', 'max:80'],
            'hero_floating_desc' => ['required', 'string', 'max:220'],

            'event_section_enabled' => ['nullable', 'boolean'],
            'event_section_title' => ['required', 'string', 'max:120'],
            'event_section_subtitle' => ['required', 'string', 'max:220'],

            'pillar_1_title' => ['required', 'string', 'max:80'],
            'pillar_1_desc' => ['required', 'string', 'max:240'],
            'pillar_2_title' => ['required', 'string', 'max:80'],
            'pillar_2_desc' => ['required', 'string', 'max:240'],
            'pillar_3_title' => ['required', 'string', 'max:80'],
            'pillar_3_desc' => ['required', 'string', 'max:240'],

            'footer_tagline' => ['required', 'string', 'max:300'],
            'footer_city' => ['required', 'string', 'max:100'],
            'footer_email' => ['required', 'string', 'max:100'],
            'footer_whatsapp' => ['required', 'string', 'max:40'],
            'footer_instagram' => ['required', 'string', 'max:60'],
            'footer_copyright' => ['required', 'string', 'max:140'],
        ]);

        $this->cmsService->update(
            $validated,
            $request->file('hero_image'),
            $request->boolean('remove_hero_image'),
            $request->file('site_logo'),
            $request->boolean('remove_site_logo'),
            $request->file('site_favicon'),
            $request->boolean('remove_site_favicon'),
        );

        return redirect()->route('admin.cms.edit')
            ->with('status', 'Konten Content Management System berhasil diperbarui dan langsung tampil di seluruh situs.');
    }

    public function reset(): RedirectResponse
    {
        $this->cmsService->reset();

        return redirect()->route('admin.cms.edit')
            ->with('status', 'Seluruh konten CMS dikembalikan ke setelan awal RANAYA.');
    }
}
