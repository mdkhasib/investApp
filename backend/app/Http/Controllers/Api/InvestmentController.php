<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenter;
use App\Models\Business;
use App\Models\Investment;
use App\Models\Transaction;
use App\Services\MetricsCalculator;
use App\Services\Money;
use App\Services\PortfolioService;
use App\Services\RiskService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InvestmentController extends Controller
{
    public function __construct(private ScheduleService $schedule, private PortfolioService $portfolio, private RiskService $risk) {}

    /** @return array<string, mixed> */
    public static function dealRules(string $prefix = 'deal'): array
    {
        return [
            $prefix => ['required', 'array'],
            "$prefix.type" => ['required', Rule::in(['fixed_percent', 'fixed_amount', 'profit_share', 'lump_sum', 'installment'])],
            "$prefix.rate_percent" => ['nullable', 'numeric', 'min:0', 'max:1000', "required_if:$prefix.type,fixed_percent", "required_if:$prefix.type,profit_share"],
            "$prefix.fixed_amount" => ['nullable', 'numeric', 'min:0', "required_if:$prefix.type,fixed_amount"],
            "$prefix.expected_monthly_profit" => ['nullable', 'numeric', 'min:0'],
            "$prefix.maturity_amount" => ['nullable', 'numeric', 'min:0', "required_if:$prefix.type,lump_sum", "required_if:$prefix.type,installment"],
            "$prefix.installments" => ['nullable', 'integer', 'min:1', 'max:360', "required_if:$prefix.type,installment"],
        ];
    }

    private function own(Request $request, Investment $investment): Investment
    {
        abort_unless($investment->user_id === $request->user()->id && $investment->type === 'individual', 404);

        return $investment;
    }

    public function index(Request $request): JsonResponse
    {
        $data = $this->portfolio->build($request->user(), ['type' => $request->query('type', 'all')]);

        return response()->json(['data' => $data['projects'], 'totals' => $data['totals']]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'business_id' => ['required', 'exists:businesses,id'],
            'title' => ['nullable', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'invested_on' => ['required', 'date'],
            'duration_months' => ['required', 'integer', 'between:1,360'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'payment_day' => ['required', 'integer', 'between:1,31'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ] + self::dealRules());

        $inv = DB::transaction(function () use ($data, $request) {
            $business = Business::findOrFail($data['business_id']);
            $inv = Investment::create([
                'user_id' => $request->user()->id,
                'business_id' => $business->id,
                'type' => 'individual',
                'title' => $data['title'] ?? $business->name,
                'start_date' => $data['invested_on'],
                'duration_months' => $data['duration_months'],
                'contact_name' => $data['contact_name'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'payment_day' => $data['payment_day'],
                'notes' => $data['notes'] ?? null,
            ]);
            $d = $data['deal'];
            $inv->terms()->create([
                'deal_type' => $d['type'],
                'rate_percent' => $d['rate_percent'] ?? null,
                'fixed_amount' => $d['fixed_amount'] ?? null,
                'expected_monthly_profit' => $d['expected_monthly_profit'] ?? null,
                'maturity_amount' => $d['maturity_amount'] ?? null,
                'installments' => $d['installments'] ?? null,
            ]);
            $inv->transactions()->create(['type' => 'investment', 'amount' => $data['amount'], 'paid_on' => $data['invested_on'], 'created_by' => $request->user()->id]);
            $this->schedule->rebuild($inv);

            return $inv;
        });

        return response()->json($this->detail($inv->fresh(['business', 'terms'])), 201);
    }

    /** @return array<string, mixed> */
    private function detail(Investment $inv): array
    {
        $this->schedule->refresh($inv);
        $position = $this->portfolio->individualPosition($inv);
        $metrics = app(MetricsCalculator::class)->fromEvents($position['events'], $position['expected'], $inv->start_date);
        $rows = $inv->schedule()->get();
        $next = $rows->first(fn ($r) => in_array($r->status, ['upcoming', 'partial'], true));

        return [
            'investment' => Presenter::investment($inv),
            'metrics' => $this->portfolio->publicMetrics($metrics) + [
                'overdue_count' => $rows->whereIn('status', ['overdue', 'missed'])->count(),
                'next_due' => $next ? ['due_date' => $next->due_date->toDateString(), 'expected_amount' => $next->expected_amount] : null,
            ],
            'schedule' => $rows->map(fn ($r) => Presenter::schedule($r))->values(),
            'transactions' => $inv->transactions()->get()->map(fn ($t) => Presenter::transaction($t))->values(),
            'documents' => $inv->documents()->get()->map(fn ($d) => Presenter::document($d))->values(),
            'business_risk' => $inv->business ? Presenter::business($inv->business) : null,
        ];
    }

    public function show(Request $request, Investment $investment): JsonResponse
    {
        return response()->json($this->detail($this->own($request, $investment)->load(['business', 'terms'])));
    }

    public function update(Request $request, Investment $investment): JsonResponse
    {
        $this->own($request, $investment);
        $data = $request->validate([
            'status' => ['sometimes', 'in:active,completed,written_off'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $investment->update($data);

        return response()->json($this->detail($investment->fresh(['business', 'terms'])));
    }

    public function storeTransaction(Request $request, Investment $investment): JsonResponse
    {
        $this->own($request, $investment);
        $data = $request->validate([
            'type' => ['required', Rule::in(Transaction::TYPES)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'paid_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'schedule_id' => ['nullable', 'integer', Rule::exists('payment_schedule', 'id')->where('investment_id', $investment->id)],
        ]);

        DB::transaction(function () use ($data, $investment, $request) {
            $scheduleId = $data['schedule_id'] ?? null;
            if (! $scheduleId && in_array($data['type'], ['profit', 'principal_return'], true)) {
                $scheduleId = $this->schedule->match($investment, $data['type'], Money::cents($data['amount']), Carbon::parse($data['paid_on']));
            }
            $investment->transactions()->create([
                'type' => $data['type'], 'amount' => $data['amount'], 'paid_on' => $data['paid_on'],
                'note' => $data['note'] ?? null, 'schedule_id' => in_array($data['type'], ['profit', 'principal_return'], true) ? $scheduleId : null,
                'created_by' => $request->user()->id,
            ]);
            if ($data['type'] === 'investment') {
                $this->schedule->rebuild($investment->load('terms'));
            } else {
                $this->schedule->refresh($investment);
            }
        });
        if ($investment->business) {
            $this->risk->recalculate($investment->business);
        }

        return response()->json($this->detail($investment->fresh(['business', 'terms'])), 201);
    }

    public function destroyTransaction(Request $request, Investment $investment, Transaction $transaction): JsonResponse
    {
        $this->own($request, $investment);
        abort_unless($transaction->investment_id === $investment->id, 404);
        $transaction->delete();
        $transaction->type === 'investment' ? $this->schedule->rebuild($investment->load('terms')) : $this->schedule->refresh($investment);

        return response()->json($this->detail($investment->fresh(['business', 'terms'])));
    }

    public function schedule(Request $request, Investment $investment): JsonResponse
    {
        $this->own($request, $investment);
        $this->schedule->refresh($investment);

        return response()->json(['data' => $investment->schedule()->get()->map(fn ($r) => Presenter::schedule($r))->values()]);
    }

    public function document(Request $request, Investment $investment): JsonResponse
    {
        $this->own($request, $investment);
        $request->validate(['file' => ['required', 'file', 'max:15360', 'mimes:jpg,jpeg,png,pdf,doc,docx'], 'name' => ['nullable', 'string', 'max:160']]);
        $doc = DocumentController::store($investment->documents(), $request);

        return response()->json(['document' => Presenter::document($doc)], 201);
    }
}
