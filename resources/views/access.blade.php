{{--
    Access (Week 4), laid out like the mockup's: the fixed permission matrix (config/database-management.php)
    for everyone with a role and, for Administrators, who has which role. AccessController passes the data;
    $rows, $sharedAdmins and $candidates only with manage-roles.
--}}
<x-app-layout title="Access" subtitle="Roles and permissions">
    <section class="card stack">
        <div>
            <h2>Roles and permissions</h2>
            <p class="sub">Access to database administration is limited to authorised users. You are signed in as {{ $roles[$myRole] }}; your role is highlighted.</p>
        </div>

        {{-- The mockup's matrix: ✓ or –, the signed-in role's column highlighted. role="img" gives each
             mark its spoken name; the sentence above names the role, so the highlight isn't colour alone. --}}
        <div class="tablewrap">
            <table class="data matrix">
                <thead>
                    <tr>
                        <th>Capability</th>
                        @foreach ($roles as $key => $label)
                            <th @class(['me' => $key === $myRole])>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permissions as $permission)
                        <tr>
                            <td>{{ $permission['label'] }}</td>
                            @foreach ($roles as $key => $label)
                                <td @class(['me' => $key === $myRole])>
                                    @if (in_array($key, $permission['roles'], true))
                                        <span class="yes" role="img" aria-label="Allowed">&#10003;</span>
                                    @else
                                        <span class="no" role="img" aria-label="Not allowed">&ndash;</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @can('manage-roles')
        <section class="card stack">
            <div class="spread">
                <div>
                    <h2>Users and roles</h2>
                    {{-- Counted apart: the role rows are paged, the Nutrastat administrators are not. --}}
                    <p class="sub">
                        {{ $rows->total() }} {{ Str::plural('person', $rows->total()) }} given a role here, and
                        {{ $sharedAdmins->count() }} Nutrastat {{ Str::plural('administrator', $sharedAdmins->count()) }}.
                        Nutrastat staff and configured local/staging test accounts can be given a role; Nutrastat administrators are Administrators here too.
                    </p>
                </div>
            </div>

            @if ($candidates->isEmpty())
                <p class="sub">Every eligible staff member and test account already has a role.</p>
            @else
                <form method="POST" action="{{ route('access.store') }}" class="stack">
                    @csrf

                    <div class="form">
                        <label class="field">Person
                            <select name="user_id" required>
                                <option value="">Choose a person</option>
                                @foreach ($candidates as $candidate)
                                    <option value="{{ $candidate->id }}" @selected(old('user_id') == $candidate->id)>
                                        {{ $candidate->first_name }} {{ $candidate->last_name }} ({{ $candidate->email }})
                                    </option>
                                @endforeach
                            </select>
                        </label>

                        {{-- No role is preselected, so Administrator is never given by accident. --}}
                        <label class="field">Role
                            <select name="role" required>
                                <option value="">Choose a role</option>
                                @foreach ($roles as $key => $label)
                                    <option value="{{ $key }}" @selected(old('role') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>

                    <div class="row">
                        <button class="btn primary" type="submit">Give access</button>
                    </div>
                </form>
            @endif

            <div class="tablewrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Since</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Nutrastat administrators come from the other system, so they have no forms here. --}}
                        @if ($rows->onFirstPage())
                            @foreach ($sharedAdmins as $admin)
                                <tr>
                                    <td>
                                        <b>{{ $admin->first_name }} {{ $admin->last_name }}</b><br>
                                        <span class="sub">{{ $admin->email }}</span>
                                    </td>
                                    <td>
                                        <span class="pill">{{ $roles['administrator'] }}</span>
                                        <span class="pill lav">From Nutrastat</span>
                                    </td>
                                    <td>—</td>
                                    <td>
                                        @if ($admin->id === $me->id)
                                            <span class="sub">You</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @endif

                        @forelse ($rows as $row)
                            @php
                                $name = $row->user ? (trim($row->user->first_name . ' ' . $row->user->last_name) ?: $row->user->email) : 'User #' . $row->user_id;
                                // A role counts only while its holder is Nutrastat staff and not a Nutrastat
                                // administrator. Such a row can only be removed, so it gets no Save.
                                $noEffect = ! $row->user?->isStaff() ? 'No longer Nutrastat staff'
                                    : ($row->user->isSharedAdministrator() ? 'Administrator in Nutrastat' : null);
                            @endphp
                            <tr>
                                <td>
                                    <b>{{ $name }}</b><br>
                                    <span class="sub">{{ $row->user?->email }}</span>
                                    @if ($noEffect)
                                        <br><span class="sub">{{ $noEffect }}, so this role has no effect.</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row->user_id === $me->id || $noEffect)
                                        <span class="pill">{{ $roles[$row->role] ?? $row->role }}</span>
                                    @else
                                        {{-- A .row, as questions/index pairs a select with its button, so Save keeps its own height. --}}
                                        <form method="POST" action="{{ route('access.update', $row->id) }}" class="row">
                                            @csrf
                                            @method('PATCH')
                                            <select name="role" aria-label="Role for {{ $name }}">
                                                @foreach ($roles as $key => $label)
                                                    <option value="{{ $key }}" @selected($row->role === $key)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn sm" type="submit">Save</button>
                                        </form>
                                    @endif
                                </td>
                                <td class="num">{{ $row->created_at->format('d M Y, H:i') }}</td>
                                <td>
                                    @if ($row->user_id === $me->id)
                                        <span class="sub">You</span>
                                    @else
                                        <div class="acts">
                                            <form method="POST" action="{{ route('access.destroy', $row->id) }}"
                                                  data-confirm="Remove the role of {{ $name }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn sm" type="submit">Remove</button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            @if ($sharedAdmins->isEmpty())
                                <tr>
                                    <td colspan="4" class="empty">Nobody has a role yet.</td>
                                </tr>
                            @endif
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $rows->links() }}
        </section>
    @endcan
</x-app-layout>
