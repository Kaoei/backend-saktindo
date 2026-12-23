@extends('layouts.dashboard',
[
    'title' => 'Edit Rak',
    'pageTitle' => 'Rak',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('rak.index').'">Rak</a></li><li class="breadcrumb-item">Edit Rak</li>'
])

@section('content')

<div class="row justify-content-center">
    <div class="col-xl-10 col-lg-11">
        <div class="card">

            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="mb-1">Edit Rak: {{ $rak->rak_kode }}</h5>
                    <small class="text-muted">
                        Kode Rak:
                        <span class="font-monospace">{{ $rak->rak_kode }}</span>
                    </small>
                </div>

                <a href="{{ route('rak.index') }}" class="btn btn-outline-secondary btn-sm">
                    Kembali
                </a>
            </div>

            <div class="card-body">

                <x-dashboard.form-alerts />

                @if (session('status'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                <form method="POST" action="{{ route('rak.update', $rak->rak_kode) }}">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label class="form-label">Kode Rak</label>
                      <input type="text"
                            name="rak_kode"
                            class="form-control @error('rak_kode') is-invalid @enderror"
                            value="{{ old('rak_kode', $rak->rak_kode) }}"
                            required>

                        @error('rak_kode')
                            <div class="invalid-feedback">
                                {{ $message }}
                            </div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Lokasi <span class="text-danger">*</span>
                        </label>

                        <input type="text"
                               name="location"
                               class="form-control @error('location') is-invalid @enderror"
                               value="{{ old('location', $rak->location) }}"
                               placeholder="Contoh: Gudang Utama / Lantai 1"
                               required>

                        @error('location')
                            <div class="invalid-feedback">
                                {{ $message }}
                            </div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        @php
                            $gudangLocations = \App\Models\WebSetting::getOptionList('gudang_locations', [
                                'js' => 'Gudang JS',
                                'sjb' => 'Gudang SJB',
                                'rk' => 'Gudang RK',
                                'nearby' => 'Gudang Nearby',
                            ]);
                            $currentGudang = strtolower((string) old('gudang', $rak->gudang ?? 'js'));
                            if ($currentGudang !== '' && !isset($gudangLocations[$currentGudang])) {
                                $gudangLocations[$currentGudang] = strtoupper(str_replace('_', ' ', $currentGudang));
                            }
                        @endphp
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="gudang_select" class="form-label mb-0">Gudang <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#optionManagerModal-gudang_locations">+ Tambah / Edit Gudang</button>
                        </div>
                        <select name="gudang" id="gudang_select" class="form-select @error('gudang') is-invalid @enderror" required>
                            @foreach($gudangLocations as $gKey => $gLabel)
                                <option value="{{ $gKey }}" @selected($currentGudang === strtolower((string) $gKey))>{{ $gLabel }}</option>
                            @endforeach
                        </select>
                        @error('gudang') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <input type="hidden" name="is_temporary" value="0">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="is_temporary" name="is_temporary" value="1" @checked(old('is_temporary', $rak->is_temporary))>
                            <label class="form-check-label fw-semibold" for="is_temporary">Rak Sementara (Temporary / Transit)</label>
                        </div>
                        <small class="text-muted">Jika dicentang, barang yang tersimpan di rak ini lebih dari 3 hari akan muncul di alert Dashboard Gudang &amp; Admin.</small>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            Update Rak
                        </button>

                        <a href="{{ route('rak.index') }}" class="btn btn-outline-secondary">
                            Batal
                        </a>
                    </div>

                </form>

            </div>

        </div>
    </div>
</div>

<x-option-type-manager
    group="gudang_locations"
    title="Kelola Lokasi Gudang"
    select-id="gudang_select"
    :options="$gudangLocations"
/>

@endsection