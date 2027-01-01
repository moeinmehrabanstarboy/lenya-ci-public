<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceExchangeRateController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        ManageWorkspaceExchangeRates $exchangeRates,
    ): Response {
        return Inertia::render(
            'workspaces/exchange-rates/index',
            $exchangeRates->pageData($workspace, $request->user()),
        );
    }

    public function store(
        Request $request,
        Workspace $workspace,
        ManageWorkspaceExchangeRates $exchangeRates,
    ): RedirectResponse {
        $validated = $request->validate([
            'quote_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'rate' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_on'],
            'source' => ['required', Rule::in(ManageWorkspaceExchangeRates::SOURCES)],
            'source_reference' => [
                'nullable',
                'string',
                'max:160',
                Rule::requiredIf(fn (): bool => in_array(
                    (string) $request->input('source'),
                    ['central_bank_reference', 'licensed_provider_reference', 'contractual_reference'],
                    true,
                )),
            ],
        ]);

        $exchangeRates->record($workspace, $request->user(), $validated);

        return back()->with('status', 'financial-exchange-rate-recorded');
    }
}
