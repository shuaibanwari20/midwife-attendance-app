<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cluster;
use App\Models\Midwife;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /** Feature 42 — global quick search for the admin topbar (JSON). */
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['midwives' => [], 'clusters' => []]);
        }
        $like = '%' . $q . '%';

        $midwives = Midwife::with('cluster')
            ->where(fn ($w) => $w->where('full_name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhere('phone', 'like', $like))
            ->orderBy('full_name')
            ->limit(6)
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->full_name,
                'code' => $m->code,
                'cluster' => $m->cluster?->name,
                'url' => route('admin.midwives.edit', $m->id),
            ]);

        $clusters = Cluster::query()
            ->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhere('village', 'like', $like)
                ->orWhere('district', 'like', $like))
            ->orderBy('name')
            ->limit(6)
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'code' => $c->code,
                'village' => $c->village,
                'url' => route('admin.clusters.edit', $c->id),
            ]);

        return response()->json(['midwives' => $midwives, 'clusters' => $clusters]);
    }
}
