@extends('layouts.dashboard')

@section('title', 'Kelola Pengguna')
@section('heading', 'Kelola pengguna')
@section('subheading', 'Pantau akun customer, UMKM, dan admin. Tangguhkan akun yang melanggar aturan.')

@section('content')
    @if (auth()->user()->hasAdminPermission('super'))
        @php
            $hasInviteErrors = $errors->hasAny(['name', 'email', 'password', 'permissions']);
        @endphp
        <div x-data="{ inviteOpen: @js($hasInviteErrors) }" class="mb-5">
            <button type="button" @click="inviteOpen = !inviteOpen" class="btn-primary text-xs">
                <x-icon name="plus" class="h-4 w-4" /> Tambah Admin Baru
            </button>

            <form x-cloak x-show="inviteOpen" x-transition method="POST" action="{{ route('admin.users.store-admin') }}" class="card mt-3 grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <div>
                    <label for="admin_name" class="label">Nama Admin</label>
                    <input id="admin_name" name="name" type="text" value="{{ old('name') }}" class="input" required>
                    @error('name')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="admin_email" class="label">Email</label>
                    <input id="admin_email" name="email" type="email" value="{{ old('email') }}" class="input" required>
                    @error('email')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="admin_password" class="label">Kata sandi</label>
                    <input id="admin_password" name="password" type="password" class="input" required>
                    @error('password')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="admin_password_confirmation" class="label">Konfirmasi sandi</label>
                    <input id="admin_password_confirmation" name="password_confirmation" type="password" class="input" required>
                </div>
                <div class="sm:col-span-2 lg:col-span-3 flex flex-wrap items-center gap-4 text-xs">
                    <span class="font-semibold text-charcoal">Hak akses:</span>
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="permissions[]" value="super" class="rounded border-line text-forest" @checked(in_array('super', old('permissions', []), true))> Super Admin</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="permissions[]" value="verification" class="rounded border-line text-forest" @checked(in_array('verification', old('permissions', ['verification', 'moderation']), true))> Verifikasi UMKM</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="permissions[]" value="finance" class="rounded border-line text-forest" @checked(in_array('finance', old('permissions', []), true))> Keuangan &amp; Payout</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="permissions[]" value="moderation" class="rounded border-line text-forest" @checked(in_array('moderation', old('permissions', ['verification', 'moderation']), true))> Moderasi</label>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary px-4 py-2 text-xs">Simpan Admin</button>
                </div>
            </form>
        </div>
    @endif

    <form
        id="admin-users-filter"
        method="GET"
        action="{{ route('admin.users.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-users-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_10rem_10rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="admin-users-q" type="search" name="q" value="{{ $search }}" placeholder="Cari nama atau email..." class="input pl-11" aria-label="Cari pengguna">
        </div>
        <select id="admin-users-role" name="role" class="input" aria-label="Filter peran">
            <option value="">Semua peran</option>
            <option value="customer" @selected($role === 'customer')>Customer</option>
            <option value="umkm" @selected($role === 'umkm')>UMKM</option>
            <option value="admin" @selected($role === 'admin')>Admin</option>
        </select>
        <select id="admin-users-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="active" @selected($status === 'active')>Aktif</option>
            <option value="suspended" @selected($status === 'suspended')>Ditangguhkan</option>
        </select>
        <a href="{{ route('admin.users.index') }}" data-realtime-link="#admin-users-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-users-list">
    @if ($users->isEmpty())
        <x-empty-state icon="users" title="Tidak ada pengguna" description="Belum ada akun yang cocok dengan filter ini." />
    @else
        <div class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Akun Pengguna &amp; Admin</h2>
                    <p class="text-xs text-muted">Kelola customer, pemilik UMKM, serta moderator admin dengan hak akses granular.</p>
                </div>
                <span class="badge-forest">{{ $users->total() }} akun</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base min-w-[760px]">
                    <thead>
                        <tr>
                            <th>Pengguna</th>
                            <th>Peran</th>
                            <th>Status</th>
                            <th>Terdaftar</th>
                            <th class="text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr x-data="{ suspend: false }">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sage text-xs font-bold text-forest">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.users.show', $user) }}" class="truncate font-medium text-charcoal hover:text-forest hover:underline">{{ $user->name }}</a>
                                            <p class="truncate text-xs text-muted">{{ $user->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <x-badge :tone="$user->isAdmin() ? 'forest' : ($user->isUmkm() ? 'amber' : 'neutral')">{{ ucfirst($user->role) }}</x-badge>
                                    @if ($user->isAdmin() && is_array($user->admin_permissions) && count($user->admin_permissions) > 0)
                                        <p class="mt-1 text-[11px] text-muted">{{ implode(', ', $user->admin_permissions) }}</p>
                                    @endif
                                </td>
                                <td>
                                    <x-badge :tone="$user->isSuspended() ? 'red' : 'sage'">{{ $user->statusLabel() }}</x-badge>
                                    @if ($user->isSuspended() && $user->suspension_reason)
                                        <p class="mt-1 max-w-xs text-xs leading-relaxed text-red-600">{{ $user->suspension_reason }}</p>
                                    @endif
                                </td>
                                <td class="text-xs text-muted">{{ $user->created_at->translatedFormat('d M Y') }}</td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        @if ($user->isSuspended())
                                            <form method="POST" action="{{ route('admin.users.reactivate', $user) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn-outline px-3 py-2 text-xs"><x-icon name="user-check" class="h-3.5 w-3.5" /> Aktifkan</button>
                                            </form>
                                        @else
                                            @if ($user->is(auth()->user()))
                                                <span class="text-xs text-muted">Akun Anda</span>
                                            @else
                                                <button type="button" @click="suspend = !suspend" class="btn-outline px-3 py-2 text-xs text-red-600"><x-icon name="user-x" class="h-3.5 w-3.5" /> Tangguhkan</button>
                                            @endif
                                        @endif
                                    </div>

                                    @if (! $user->isSuspended() && ! $user->is(auth()->user()))
                                        <div x-cloak x-show="suspend" x-transition class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3">
                                            <form method="POST" action="{{ route('admin.users.suspend', $user) }}" class="space-y-2">
                                                @csrf
                                                @method('PATCH')
                                                <label for="reason-{{ $user->id }}" class="label text-red-700">Alasan penangguhan</label>
                                                <textarea id="reason-{{ $user->id }}" name="suspension_reason" rows="2" class="input" placeholder="Jelaskan alasan akun ini ditangguhkan." required></textarea>
                                                <div class="flex gap-2">
                                                    <button type="submit" class="btn-danger px-3 py-2 text-xs">Tangguhkan akun</button>
                                                    <button type="button" @click="suspend = false" class="btn-ghost px-3 py-2 text-xs">Batal</button>
                                                </div>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-8">{{ $users->links() }}</div>
    @endif
    </div>
@endsection
