<?php

namespace App\Services;

/** Bounded DataTables reads; callers supply already-authorized queries and columns. */
final class PartnerHistoryPage
{
    private array $counts = [];

    public function get($query, string $date, array $search, string $id, array $order = [])
    {
        if (!request()->boolean('partner_history')) {
            return $query->get();
        }
        \Illuminate\Support\Facades\Validator::make(request()->all(), [
            'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', ...(request('from') ? ['after_or_equal:from'] : [])],
            'search.value' => 'nullable|string|max:150',
            'start' => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:100',
        ])->validate();
        $total = (clone $query)->reorder()->count();
        $this->applyFilters($query, $date, $search, request('from'), request('to'), request('search.value'));
        $this->counts = ['draw' => (int) request('draw'), 'recordsTotal' => $total,
            'recordsFiltered' => (clone $query)->reorder()->count()];
        // Fixed chronology avoids accepting arbitrary SQL column names from clients.
        $query->reorder();
        foreach ($order ?: [$date, $id] as $column) $query->orderByDesc($column);
        return $query->offset((int) request('start', 0))->limit((int) request('length', 10))->get();
    }

    public function response($rows)
    {
        return response()->json(['data' => $rows, ...$this->counts]);
    }

    public function applyFilters($query, string $date, array $search, ?string $from, ?string $to, ?string $term): void
    {
        if ($from) $query->where($date, '>=', $from.' 00:00:00');
        if ($to) $query->where($date, '<', \Carbon\Carbon::parse($to)->addDay()->format('Y-m-d'));
        if (($term = trim((string) $term)) !== '') {
            $query->where(function ($q) use ($search, $term) {
                foreach ($search as $column) $q->orWhere($column, 'like', '%'.$term.'%');
            });
        }
    }
}
