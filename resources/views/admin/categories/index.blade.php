@extends('layouts.dashboard')

@section('title', 'Kelola Kategori')
@section('heading', 'Kelola kategori')
@section('subheading', 'Atur taksonomi kategori produk dan UMKM RANAYA.')

@section('content')
    <div class="grid gap-6 xl:grid-cols-[20rem_1fr]">
        <form method="POST" action="{{ route('admin.categories.store') }}" class="card h-fit space-y-4 p-5">
            @csrf
            <h2 class="font-serif text-xl text-forest">Tambah kategori</h2>

            <div>
                <label for="name" class="label">Nama kategori</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" placeholder="Mis. Fashion Lokal" required>
                @error('name')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="icon" class="label">Ikon</label>
                <select id="icon" name="icon" class="input" required>
                    @foreach ($iconOptions as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('icon')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="btn-primary w-full">Simpan kategori</button>
        </form>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="table-base min-w-[640px]">
                    <thead>
                        <tr><th>Kategori</th><th>Slug</th><th>Produk</th><th>UMKM</th><th class="text-right">Aksi</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($categories as $category)
                            <tr>
                                <td>
                                    <form method="POST" action="{{ route('admin.categories.update', $category) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="text" name="name" value="{{ $category->name }}" class="input max-w-[11rem] py-1.5 text-xs" required>
                                        <select name="icon" class="input max-w-[9rem] py-1.5 text-xs">
                                            @foreach ($iconOptions as $key => $label)
                                                <option value="{{ $key }}" @selected($category->icon === $key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn-outline px-2.5 py-1.5 text-xs">Simpan</button>
                                    </form>
                                </td>
                                <td class="font-mono text-xs text-muted">{{ $category->slug }}</td>
                                <td class="text-sm">{{ $category->products_count }}</td>
                                <td class="text-sm">{{ $category->business_profiles_count }}</td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('admin.categories.destroy', $category) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-ghost px-2.5 py-1.5 text-xs text-red-600 hover:bg-red-50">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
