<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePolicyRequest;
use App\Http\Requests\UpdatePolicyRequest;
use App\Models\Agent;
use App\Models\Policy;
use App\Models\Promoter;
use App\Services\ProductCommissionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PolicyController extends Controller
{
    public function __construct(private ProductCommissionService $productCommissionService) {}

    /**
     * Obtiene el mapa de producto → { agent_percentage, promoter_percentage }
     * desde los esquemas de comisión activos (última versión vigente).
     */
    public function getProductCommissionMap(): array
    {
        return $this->productCommissionService->map();
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $policies = Policy::with('agent.promoter')->visibleTo($user)->latest()->get();

        return Inertia::render('Policies/Index', [
            'policies' => $policies,
            'promoters' => Promoter::query()->visibleTo($user)->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Policies/Create', [
            'agents' => Agent::where('is_active', true)->visibleTo($request->user())->orderBy('name')->get(),
            'productCommissionMap' => $this->getProductCommissionMap(),
        ]);
    }

    public function store(StorePolicyRequest $request)
    {
        $validated = $request->validated();

        // El agente debe estar dentro del alcance de datos del usuario
        $this->authorize('view', Agent::findOrFail($validated['agent_id']));

        Policy::create($validated);

        return redirect()->route('policies.index')->with('success', 'Póliza creada exitosamente.');
    }

    /**
     * Actualiza solo el estatus de una póliza.
     */
    public function updateStatus(Request $request, Policy $policy)
    {
        $this->authorize('update', $policy);

        $validated = $request->validate([
            'status' => 'required|string|in:'.implode(',', Policy::STATUSES),
        ], [
            'status.in' => 'El estatus seleccionado no es válido.',
        ]);

        $policy->changeStatus($validated['status']);

        return back()->with('success', "Estatus cambiado a \"{$validated['status']}\".");
    }

    public function show(Policy $policy)
    {
        $this->authorize('view', $policy);

        $policy->load('agent.promoter');

        return Inertia::render('Policies/Show', [
            'policy' => $policy,
        ]);
    }

    public function edit(Request $request, Policy $policy)
    {
        $this->authorize('update', $policy);

        return Inertia::render('Policies/Edit', [
            'policy' => $policy,
            'agents' => Agent::where('is_active', true)->visibleTo($request->user())->orderBy('name')->get(),
            'productCommissionMap' => $this->getProductCommissionMap(),
        ]);
    }

    public function update(UpdatePolicyRequest $request, Policy $policy)
    {
        $this->authorize('update', $policy);

        $validated = $request->validated();

        if (isset($validated['agent_id']) && (int) $validated['agent_id'] !== (int) $policy->agent_id) {
            $this->authorize('view', Agent::findOrFail($validated['agent_id']));
        }

        $policy->update($validated);

        return redirect()->route('policies.index')->with('success', 'Póliza actualizada exitosamente.');
    }

    public function destroy(Policy $policy)
    {
        $this->authorize('delete', $policy);

        $policy->delete();

        return redirect()->route('policies.index')->with('success', 'Póliza eliminada.');
    }
}
