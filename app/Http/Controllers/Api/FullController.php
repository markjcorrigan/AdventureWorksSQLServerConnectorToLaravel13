<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\Full\FullRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class FullController extends Controller
{
    public function __construct(private FullRepository $repo)
    {
    }

    public function health(Request $request): JsonResponse
    {
        $work = fn ($c) => $c->selectOne('SELECT DB_NAME() AS db, @@SPID AS spid');
        $row = $request->boolean('retry') ? $this->repo->connector()->run($work, 3, 100) : $work($this->repo->db());

        return response()->json(['ok' => true, 'db' => $row->db, 'spid' => (int) $row->spid]);
    }

    public function orders(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $per = min(100, max(1, (int) $request->query('per_page', 20)));
        $sort = (string) $request->query('sort', 'SalesOrderID');
        $dir = (string) $request->query('dir', 'asc');
        $search = (string) $request->query('search', '');

        if ($request->boolean('simple')) {
            $p = $this->repo->ordersSimple($page, $per, $sort, $dir, $search);

            return response()->json(['data' => $p->items(), 'page' => $p->currentPage(), 'has_more' => $p->hasMorePages()]);
        }
        $p = $this->repo->orders($page, $per, $sort, $dir, $search);

        return response()->json(['data' => $p->items(), 'page' => $p->currentPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()]);
    }

    public function order(int $id): JsonResponse
    {
        $o = $this->repo->order($id);

        return $o ? response()->json($o) : response()->json(['error' => 'not found'], 404);
    }

    public function people(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if ($term === '') {
            return response()->json(['error' => 'q is required'], 422);
        }

        return response()->json(['data' => $this->repo->people($term, $request->boolean('prefix'))]);
    }

    public function salesByMonth(Request $request): JsonResponse
    {
        $rows = $request->boolean('cached')
            ? Cache::remember('full.sales-by-month', 30, fn () => $this->repo->salesByMonth())
            : $this->repo->salesByMonth();

        return response()->json(['months' => count($rows), 'data' => $rows]);
    }

    public function topProducts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->repo->topProducts(min(50, max(1, (int) $request->query('limit', 10))))]);
    }

    public function slow(Request $request): JsonResponse
    {
        $ms = min(5000, max(0, (int) $request->query('ms', 500)));
        $this->repo->holdConnection($ms);

        return response()->json(['held_ms' => $ms]);
    }

    public function write(Request $request): JsonResponse
    {
        $id = $this->repo->write((int) $request->input('worker', 0), mb_substr((string) $request->input('payload', ''), 0, 200));

        return response()->json(['id' => $id], 201);
    }
}
