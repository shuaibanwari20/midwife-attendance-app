<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cluster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClusterAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.clusters.index', [
            'clusters' => Cluster::withCount('midwives')->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.clusters.form', [
            'cluster' => null,
            'nextNumber' => self::nextNumber(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        Cluster::create($data);

        return redirect()->route('admin.clusters.index')->with('ok', 'کلستر جدید ایجاد شد.');
    }

    public function edit(int $id): View
    {
        return view('admin.clusters.form', ['cluster' => Cluster::findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $cluster = Cluster::findOrFail($id);
        $cluster->update($this->validated($request, $id));

        return redirect()->route('admin.clusters.index')->with('ok', 'کلستر ویرایش شد.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $cluster = Cluster::findOrFail($id);

        if ($cluster->midwives()->exists()) {
            return back()->withErrors(['delete' => 'این کلستر قابله دارد و حذف نمی‌شود. ابتدا قابله‌ها را منتقل کنید.']);
        }

        $cluster->delete();

        return redirect()->route('admin.clusters.index')->with('ok', 'کلستر حذف شد.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'number' => ['required', 'integer', 'min:1', 'max:999'],
            'name' => ['required', 'string', 'max:120'],
            'village' => ['required', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:20', 'max:5000'],
            'active' => ['nullable', 'boolean'],
        ], [
            'number.required' => 'شمارهٔ کلستر را وارد کنید.',
            'number.integer' => 'شمارهٔ کلستر باید عدد باشد.',
            'name.required' => 'نام کلستر را وارد کنید.',
            'village.required' => 'نام قریه را وارد کنید.',
            'lat.required' => 'موقعیت را روی نقشه انتخاب کنید.',
            'lat.between' => 'عرض جغرافیایی نامعتبر است.',
            'lng.required' => 'موقعیت را روی نقشه انتخاب کنید.',
            'radius_m.required' => 'شعاع ساحه را وارد کنید.',
        ]) + ['active' => $request->boolean('active')];

        // The cluster number IS its code (C-07 …) — the admin sets it by hand
        // (his order, 2026-11-28); it must stay unique across clusters.
        $code = 'C-'.str_pad((string) ((int) $data['number']), 2, '0', STR_PAD_LEFT);
        $taken = Cluster::where('code', $code)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
        if ($taken) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'number' => 'این شماره قبلاً برای کلستر دیگری استفاده شده است.',
            ]);
        }

        unset($data['number']);
        $data['code'] = $code;

        return $data;
    }

    /** Next free cluster number: highest number in use + 1. */
    private static function nextNumber(): int
    {
        $max = 0;
        foreach (Cluster::pluck('code') as $code) {
            $max = max($max, (int) preg_replace('/\D+/', '', (string) $code));
        }

        return $max + 1;
    }
}
