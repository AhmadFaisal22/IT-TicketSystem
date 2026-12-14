<?php

namespace App\Http\Controllers\Api;

use App\Exports\SecurityLogsExport;
use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SecurityLogController extends Controller
{
    // Keep spreadsheet generation bounded even for a very busy month.
    private const EXPORT_LIMIT = 5000;

    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request);
        $counts = (clone $query)->selectRaw('result, count(*) as total')
            ->groupBy('result')->pluck('total', 'result');

        $page = $this->withResult($query, $request)->paginate(25);

        return response()->json([
            'data' => $page->items(),
            'from' => $page->firstItem() ?? 0,
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'counts' => $counts,
            'actions' => SecurityLog::ACTIONS,
            'results' => SecurityLog::RESULTS,
            'retention_days' => config('app.security_log_days'),
            'export_limit' => self::EXPORT_LIMIT,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $query = $this->withResult($this->filtered($request), $request);
        $events = $query->limit(self::EXPORT_LIMIT + 1)->get();
        abort_if($events->count() > self::EXPORT_LIMIT, 422, 'Narrow the filters before exporting.');

        $response = Excel::download(
            new SecurityLogsExport($events, $request->input('locale') ?: 'en'),
            'security-log-'.now()->format('Y-m-d').'.xlsx'
        );
        SecurityLog::record($request, 'logs_exported', actor: $request->user());

        return $response;
    }

    /** List, totals and export use the same user, IP, action and time window. */
    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'user' => 'nullable|string|max:100',
            'ip' => 'nullable|ip',
            'action' => ['nullable', 'string', Rule::in(array_keys(SecurityLog::ACTIONS))],
            'result' => ['nullable', 'string', Rule::in(array_keys(SecurityLog::RESULTS))],
            'from' => 'nullable|date_format:Y-m-d\TH:i:s.v\Z',
            'until' => ['nullable', 'date_format:Y-m-d\TH:i:s.v\Z', Rule::when($request->filled('from'), 'after:from')],
            'page' => 'sometimes|integer|min:1|max:1000000',
            'locale' => 'nullable|in:en,zh',
        ]);

        $query = SecurityLog::where('created_at', '>=', now()->subDays(config('app.security_log_days')));
        if (isset($data['from'])) {
            $query->where('created_at', '>=', Carbon::parse($data['from']));
        }
        if (isset($data['until'])) {
            $query->where('created_at', '<', Carbon::parse($data['until']));
        }
        if (isset($data['ip'])) {
            $query->where('ip_address', $data['ip']);
        }
        if (isset($data['action'])) {
            $query->where('action', $data['action']);
        }
        if (isset($data['user'])) {
            $name = trim($data['user']);
            $query->where(function (Builder $q) use ($name) {
                $term = '%'.strtr(mb_strtolower($name), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $q->whereRaw("LOWER(actor_name) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("LOWER(target_name) LIKE ? ESCAPE '!'", [$term]);
                if (preg_match('/^#?([0-9]{1,18})$/', $name, $match)) {
                    $q->orWhere('actor_id', $match[1])->orWhere('target_id', $match[1]);
                }
            });
        }

        return $query;
    }

    private function withResult(Builder $query, Request $request): Builder
    {
        if ($request->filled('result')) {
            $query->where('result', $request->input('result'));
        }

        return $query->latest()->orderByDesc('id');
    }
}
