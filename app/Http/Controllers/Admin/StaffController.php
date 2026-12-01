<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffIndexRequest;
use App\Http\Requests\Admin\StaffStoreRequest;
use App\Http\Requests\Admin\StaffUpdateRequest;
use App\Models\User;
use App\Services\StaffService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class StaffController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('password.confirm', only: ['store', 'update', 'destroy']),
        ];
    }

    public function __construct(private StaffService $staffService) {}

    public function index(StaffIndexRequest $request): View
    {
        $roles = $this->staffService->roles();
        $filters = $request->validated();

        return view('admin.staff.index', [
            'staff' => $this->staffService->paginate($filters),
            'roles' => $roles,
        ]);
    }

    public function create(): View
    {
        return view('admin.staff.create', ['roles' => $this->staffService->roles()]);
    }

    public function store(StaffStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $staff = $this->staffService->create($data);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.staff.index')->with('success', "Staff account {$staff->name} created.");
    }

    public function edit(User $staff): View
    {
        $this->ensureStaff($staff);

        return view('admin.staff.edit', [
            'staff' => $staff,
            'roles' => $this->staffService->roles(),
        ]);
    }

    public function update(StaffUpdateRequest $request, User $staff): RedirectResponse
    {
        $this->ensureStaff($staff);

        $data = $request->validated();

        try {
            $this->staffService->update($staff, $data);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.staff.index')->with('success', "Staff account {$staff->name} updated.");
    }

    public function destroy(User $staff): RedirectResponse
    {
        $this->ensureStaff($staff);

        $this->staffService->deactivate($staff);

        return redirect()->route('admin.staff.index')->with('success', "Staff account {$staff->name} deactivated.");
    }

    private function ensureStaff(User $staff): void
    {
        abort_unless($this->staffService->manages($staff), 404);
    }
}
