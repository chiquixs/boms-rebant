<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Support\BomsCache;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ActivityLogController extends Controller
{
    // nilai filter di view => nama role di database
    private const ROLE_MAP = [
        'admin' => 'admin',
        'production' => 'produksi',
    ];

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $cacheKey = md5(json_encode([$request->url(), $request->query(), now()->toDateString()]));

        $isPgsql = DB::connection()->getDriverName() === 'pgsql';
        $likeOp = $isPgsql ? 'ilike' : 'like';

        $payload = BomsCache::remember(
            [BomsCache::DOMAIN_LOGS, BomsCache::DOMAIN_USERS],
            "admin_activity_logs:{$cacheKey}",
            function () use ($request, $search, $isPgsql, $likeOp): array {
                $paginator = ActivityLog::with('user.role')
                    ->when($search !== '', function ($q) use ($search, $isPgsql, $likeOp) {
                        $like = '%'.$search.'%';

                        $q->where(function ($w) use ($like, $search, $isPgsql, $likeOp): void {
                            $w->where('description', $likeOp, $like)
                                ->orWhere('action', $likeOp, $like)
                                ->orWhere('entity_type', $likeOp, $like)
                                ->orWhereHas('user', fn ($u) => $u->where('name', $likeOp, $like));

                            if ($isPgsql) {
                                $w->orWhereRaw('metadata::text ilike ?', [$like]);
                            } else {
                                $w->orWhereRaw("LOWER(COALESCE(metadata, '')) LIKE ?", ['%'.mb_strtolower($search).'%']);
                            }
                        });
                    })
                    ->when($this->active($request, 'module'), fn ($q) => $q->where('entity_type', $request->module))
                    ->when($this->active($request, 'user') && isset(self::ROLE_MAP[$request->user]), fn ($q) => $q->whereHas('user.role', fn ($r) => $r->where('name', self::ROLE_MAP[$request->user])))
                    ->when($this->since($request->query('period')), fn ($q, $since) => $q->where('created_at', '>=', $since))
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->paginate(15);

                $todayStart = now()->startOfDay()->toDateTimeString();

                $agg = DB::table('activity_logs as al')
                    ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
                    ->leftJoin('roles as r', 'r.id', '=', 'u.role_id')
                    ->selectRaw("
                        COUNT(*) as total,
                        COALESCE(SUM(CASE WHEN al.created_at >= ? THEN 1 ELSE 0 END), 0) as today_count,
                        COALESCE(SUM(CASE WHEN r.name = 'admin' THEN 1 ELSE 0 END), 0) as admin_count,
                        COALESCE(SUM(CASE WHEN r.name = 'produksi' THEN 1 ELSE 0 END), 0) as production_count
                    ", [$todayStart])
                    ->first();

                $summary = [
                    'total' => (int) ($agg->total ?? 0),
                    'today' => (int) ($agg->today_count ?? 0),
                    'admin' => (int) ($agg->admin_count ?? 0),
                    'production' => (int) ($agg->production_count ?? 0),
                ];

                return [
                    'items' => collect($paginator->items())->map(fn (ActivityLog $log): array => [
                        'attributes' => $log->getAttributes(),
                        'user' => $log->user?->getAttributes(),
                        'role' => $log->user?->role?->getAttributes(),
                    ])->all(),
                    'total' => $paginator->total(),
                    'per_page' => $paginator->perPage(),
                    'current_page' => $paginator->currentPage(),
                    'summary' => $summary,
                ];
            }
        );

        $logModels = collect($payload['items'])->map(function (array $row): ActivityLog {
            /** @var ActivityLog $log */
            $log = BomsCache::hydrateModel(ActivityLog::class, $row['attributes']);
            $user = BomsCache::hydrateModel(User::class, $row['user']);
            if ($user !== null) {
                $user->setRelation('role', BomsCache::hydrateModel(Role::class, $row['role']));
            }
            $log->setRelation('user', $user);

            return $log;
        });

        $logs = (new LengthAwarePaginator(
            $logModels,
            $payload['total'],
            $payload['per_page'],
            $payload['current_page'],
            ['path' => $request->url()]
        ))->withQueryString();

        $summary = $payload['summary'];

        return view('admin.activity-logs.index', compact('logs', 'summary'));
    }

    private function active(Request $request, string $key): bool
    {
        return $request->filled($key) && $request->query($key) !== 'all';
    }

    private function since(?string $period)
    {
        return match ($period) {
            'today' => now()->startOfDay(),
            '7days' => now()->subDays(7)->startOfDay(),
            '30days' => now()->subDays(30)->startOfDay(),
            default => null,
        };
    }
}
