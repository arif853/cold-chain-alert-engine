<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\MemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MemberController extends Controller
{
    public function __construct(private TenantContext $tenant)
    {
    }

    public function index(Request $request)
    {
        Gate::authorize('view-tenant');

        return MemberResource::collection($this->current()->users()->orderBy('name')->paginate($this->perPage($request)));
    }

    public function store(MemberRequest $request): JsonResponse
    {
        Gate::authorize('manage-tenant');
        $d = $request->validated();

        // Existing accounts are attached without touching their name/password; the response is
        // identical either way so an owner cannot probe which e-mails exist elsewhere.
        $user = User::firstOrCreate(['email' => $d['email']], ['name' => $d['name'], 'password' => $d['password']]);

        if ($this->current()->users()->whereKey($user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Already a member of this tenant.']);
        }
        $this->current()->users()->attach($user->id, ['role' => $d['role']]);

        return response()->json(['data' => ['email' => $d['email'], 'role' => $d['role']]], 201);
    }

    public function update(MemberRequest $request, int $userId)
    {
        Gate::authorize('manage-tenant');
        $member = $this->current()->users()->whereKey($userId)->firstOrFail(); // not a member => 404

        if ($request->validated('role') !== Role::Owner->value) {
            $this->guardLastOwner($member);
        }
        $this->current()->users()->updateExistingPivot($member->id, ['role' => $request->validated('role')]);

        return new MemberResource($this->current()->users()->whereKey($userId)->first());
    }

    public function destroy(int $userId): Response
    {
        Gate::authorize('manage-tenant');
        $member = $this->current()->users()->whereKey($userId)->firstOrFail();

        $this->guardLastOwner($member);
        $this->current()->users()->detach($member->id);

        return response()->noContent();
    }

    private function guardLastOwner(User $member): void
    {
        $isOwner = $member->pivot->role === Role::Owner->value;
        $owners = $this->current()->users()->wherePivot('role', Role::Owner->value)->count();

        if ($isOwner && $owners <= 1) {
            throw ValidationException::withMessages(['role' => 'A tenant must keep at least one owner.']);
        }
    }

    private function current(): Tenant
    {
        return Tenant::query()->findOrFail($this->tenant->requireId());
    }
}
