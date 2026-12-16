<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\OwnerInterpellation;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class BusinessInterpellationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        $query = OwnerInterpellation::with('tenant:id,name,slug')
            ->where('owner_id', $user->id)
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at');

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', (int) $request->query('tenant_id'));
        }
        if (in_array($request->query('status'), [OwnerInterpellation::STATUS_OPEN, OwnerInterpellation::STATUS_CLOSED], true)) {
            $query->where('status', $request->query('status'));
        }

        $items = $query->get()->map(fn (OwnerInterpellation $item) => $this->serialize($item))->values()->all();

        return response()->json([
            'items' => $items,
            'open_count' => collect($items)->where('status', OwnerInterpellation::STATUS_OPEN)->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'title' => ['required', 'string', 'max:180'],
            'director_name' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', Rule::in(array_keys(OwnerInterpellation::CATEGORIES))],
            'metric_label' => ['nullable', 'string', 'max:120'],
            'captured_amount' => ['nullable', 'integer'],
            'period_label' => ['nullable', 'string', 'max:80'],
            'note' => ['required', 'string', 'max:5000'],
            'adjustment_proposal' => ['nullable', 'string', 'max:5000'],
        ]);

        $tenant = Tenant::findOrFail($validated['tenant_id']);
        if ($tenant->owner_id !== $user->id) {
            abort(403, 'Cet établissement ne vous appartient pas.');
        }

        $item = OwnerInterpellation::create([
            'owner_id' => $user->id,
            'tenant_id' => $tenant->id,
            'title' => trim($validated['title']),
            'director_name' => isset($validated['director_name']) ? trim($validated['director_name']) ?: null : null,
            'category' => $validated['category'] ?? 'general',
            'metric_label' => $validated['metric_label'] ?? null,
            'captured_amount' => $validated['captured_amount'] ?? null,
            'period_label' => $validated['period_label'] ?? null,
            'note' => trim($validated['note']),
            'adjustment_proposal' => isset($validated['adjustment_proposal']) ? trim($validated['adjustment_proposal']) ?: null : null,
            'status' => OwnerInterpellation::STATUS_OPEN,
        ]);

        AuditLog::record($user->id, 'owner_interpellation_created', "Note propriétaire « {$item->title} » ({$tenant->name})", 'business');

        return response()->json([
            'item' => $this->serialize($item->load('tenant:id,name,slug')),
        ], 201);
    }

    public function update(Request $request, OwnerInterpellation $interpellation): JsonResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner() || $interpellation->owner_id !== $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['nullable', Rule::in([OwnerInterpellation::STATUS_OPEN, OwnerInterpellation::STATUS_CLOSED])],
            'director_name' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:5000'],
            'adjustment_proposal' => ['nullable', 'string', 'max:5000'],
            'resolution_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $updates = [];
        foreach (['director_name', 'note', 'adjustment_proposal', 'resolution_note'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updates[$field] = $validated[$field] !== null ? (trim($validated[$field]) ?: null) : null;
            }
        }
        if (isset($validated['status'])) {
            $updates['status'] = $validated['status'];
            $updates['closed_at'] = $validated['status'] === OwnerInterpellation::STATUS_CLOSED ? now() : null;
        }

        $interpellation->update($updates);

        return response()->json([
            'item' => $this->serialize($interpellation->fresh()->load('tenant:id,name,slug')),
        ]);
    }

    public function destroy(OwnerInterpellation $interpellation): JsonResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner() || $interpellation->owner_id !== $user->id) {
            abort(403);
        }

        $interpellation->delete();

        return response()->json(['deleted' => true]);
    }

    private function serialize(OwnerInterpellation $item): array
    {
        return [
            'id' => $item->id,
            'tenant_id' => $item->tenant_id,
            'establishment' => $item->tenant?->name ?? '—',
            'slug' => $item->tenant?->slug ?? '',
            'title' => $item->title,
            'director_name' => $item->director_name,
            'category' => $item->category,
            'category_label' => OwnerInterpellation::CATEGORIES[$item->category] ?? 'Général',
            'metric_label' => $item->metric_label,
            'captured_amount' => $item->captured_amount,
            'period_label' => $item->period_label,
            'note' => $item->note,
            'adjustment_proposal' => $item->adjustment_proposal,
            'status' => $item->status,
            'resolution_note' => $item->resolution_note,
            'closed_at' => $item->closed_at?->format('d/m/Y H:i'),
            'created_at' => $item->created_at?->format('d/m/Y H:i'),
        ];
    }
}
