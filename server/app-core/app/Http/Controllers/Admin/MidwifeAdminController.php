<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cluster;
use App\Models\Midwife;
use App\Models\MonthlyWorkReport;
use App\Support\ReportPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class MidwifeAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.midwives.index', [
            'midwives' => Midwife::with('cluster')->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.midwives.form', [
            'midwife' => null,
            'clusters' => Cluster::orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['pin_hash'] = Hash::make($data['pin']);
        unset($data['pin']);
        $data['code'] = $this->nextCode();
        $data['active'] = $request->boolean('active', true);

        Midwife::create($data);

        return redirect()->route('admin.midwives.index')->with('ok', 'قابله جدید ثبت شد.');
    }

    public function edit(int $id): View
    {
        $midwife = Midwife::findOrFail($id);

        return view('admin.midwives.form', [
            'midwife' => $midwife,
            'clusters' => Cluster::orderBy('code')->get(),
            'bioState' => \App\Support\BiometricGuard::state($midwife),
            'bioKey' => \App\Models\BiometricKey::where('midwife_id', $midwife->id)->latest('id')->first(),
        ]);
    }

    /**
     * Issue a one-time fingerprint enrollment code (30 minutes). The plain
     * code is flashed to the session once so the admin can read it to the
     * midwife in person — it is never stored in plain text.
     */
    public function issueBiometricCode(int $id): RedirectResponse
    {
        $midwife = Midwife::findOrFail($id);
        $plain = (string) random_int(100000, 999999);

        \App\Models\BiometricCode::create([
            'midwife_id' => $midwife->id,
            'code_hash' => \Illuminate\Support\Facades\Hash::make($plain),
            'expires_at' => now()->addMinutes(30),
        ]);

        return back()
            ->with('ok', 'کد ثبت‌نام اثر انگشت ساخته شد.')
            ->with('bio_code', $plain);
    }

    /**
     * Unbind the midwife's phone: clears device_id so the next login
     * (new phone / reinstalled app) binds fresh, and revokes her
     * existing sessions so the old phone is signed out everywhere.
     */
    public function resetDevice(int $id): RedirectResponse
    {
        $midwife = Midwife::findOrFail($id);
        $midwife->device_id = null;
        $midwife->save();
        $midwife->tokens()->delete();

        return back()->with('ok', 'اتصال دستگاه قابله «'.$midwife->full_name.'» پاک شد. حالا می‌تواند با گوشی تازه وارد شود.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $midwife = Midwife::findOrFail($id);
        $data = $this->validated($request, (int) $midwife->id);

        if (! empty($data['pin'])) {
            $data['pin_hash'] = Hash::make($data['pin']);
        }
        unset($data['pin']);
        $data['active'] = $request->boolean('active');

        $midwife->update($data);

        return redirect()->route('admin.midwives.index')->with('ok', 'معلومات قابله ویرایش شد.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $midwife = Midwife::findOrFail($id);
        $midwife->update(['active' => false]);

        return redirect()->route('admin.midwives.index')->with('ok', 'قابله غیرفعال شد (سوابق حفظ شد).');
    }

    /** Permanent delete (his order 2026-11-28): the midwife AND every record
     *  of hers — attendances, leaves, reports + photos, biometric keys,
     *  tokens — are removed in one transaction. No way back. */
    public function forceDestroy(int $id): RedirectResponse
    {
        $midwife = Midwife::findOrFail($id);
        $name = $midwife->full_name;

        // Photo files live OUTSIDE the database (Supabase bucket / local
        // disk): delete them BEFORE the transaction so the transaction
        // holds only SQL statements — an external HTTP call inside a DB
        // transaction is what made this flow fail live (2026-11-29).
        foreach (MonthlyWorkReport::where('midwife_id', $midwife->id)->get() as $report) {
            foreach (MonthlyWorkReport::PHOTO_KINDS as $kind) {
                $path = $report->photoPath($kind);
                if ($path) {
                    ReportPhotos::delete($path);
                }
            }
        }
        Storage::disk('local')->deleteDirectory('work-reports/'.$midwife->id);

        DB::transaction(function () use ($midwife) {
            foreach ([
                'attendances', 'leaves', 'problem_reports', 'monthly_work_reports',
                'work_report_daily_entries', 'survey_responses', 'notifications',
                'notification_reads', 'biometric_keys', 'biometric_codes',
                'biometric_challenges',
            ] as $table) {
                DB::table($table)->where('midwife_id', $midwife->id)->delete();
            }
            $midwife->tokens()->delete();
            $midwife->delete();
        });

        return redirect()->route('admin.midwives.index')
            ->with('ok', 'قابله «'.$name.'» و تمام سوابقش کاملاً حذف شد.');
    }

    public function resetPin(Request $request, int $id): RedirectResponse
    {
        $midwife = Midwife::findOrFail($id);
        $request->validate([
            'pin' => ['required', 'string', 'min:4', 'max:8'],
        ], [
            'pin.required' => 'پین جدید را وارد کنید.',
            'pin.min' => 'پین حداقل 4 رقم باشد.',
        ]);

        $midwife->update(['pin_hash' => Hash::make($request->input('pin'))]);

        return back()->with('ok', 'پین '.$midwife->full_name.' تغییر کرد.');
    }

    public function unbindDevice(int $id): RedirectResponse
    {
        $midwife = Midwife::findOrFail($id);
        $midwife->update(['device_id' => null]);

        return back()->with('ok', 'اتصال دستگاه '.$midwife->full_name.' قطع شد. او می‌تواند با دستگاه جدید وارد شود.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'cluster_id' => ['required', 'exists:clusters,id'],
            'pin' => ['nullable', 'string', 'min:4', 'max:8'],
            'leave_balance' => ['nullable', 'integer', 'min:0', 'max:365'],
        ], [
            'full_name.required' => 'نام قابله را وارد کنید.',
            'cluster_id.required' => 'کلستر را انتخاب کنید.',
            'cluster_id.exists' => 'کلستر نامعتبر است.',
            'pin.min' => 'پین حداقل 4 رقم باشد.',
        ]) + ['leave_balance' => (int) $request->input('leave_balance', 12)];
    }

    private function nextCode(): string
    {
        $max = (int) Midwife::max('id');

        return 'MW-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }
}
