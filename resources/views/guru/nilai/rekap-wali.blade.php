<x-dynamic-component :component="'layouts.guru'">
    <x-slot name="header">Rekap Hasil Belajar & Approval Wali Kelas</x-slot>

    <!-- Info Tahun Ajaran & Alur Approval -->
    <div class="bg-teal-50 border border-teal-200 text-teal-900 rounded-xl px-4 py-2.5 mb-4 flex flex-col sm:flex-row sm:items-center justify-between text-xs gap-2">
        <div class="flex items-center space-x-2">
            <span class="w-2 h-2 rounded-full bg-teal-600 animate-pulse"></span>
            <span>Tahun Ajaran: <strong class="font-bold">{{ $taAktif?->nama ?? '2026/2027' }}</strong> &bull; Semester: <strong class="font-bold capitalize">{{ $semAktif?->semester ?? 'Ganjil' }}</strong></span>
        </div>
        <span class="text-[11px] text-teal-700 font-medium">Nilai dari Guru Mapel wajib di-approve Wali Kelas sebelum tampil ke Wali Murid</span>
    </div>

    <!-- Ringkasan Status Approval & Filter Kelas -->
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm lg:col-span-2 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
            <form method="GET" action="{{ route('guru.nilai.rekap-wali') }}" class="flex-1">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Rombel Kelas</label>
                <select name="kelas_id" onchange="this.form.submit()" class="w-full text-xs rounded-lg border-gray-300 focus:ring-teal-500 focus:border-teal-500 font-semibold text-gray-800">
                    @foreach($daftarKelas as $k)
                        <option value="{{ $k->id }}" {{ $k->id == $kelasId ? 'selected' : '' }}>
                            {{ $k->nama_kelas }}
                        </option>
                    @endforeach
                </select>
            </form>

            @if($statistikApproval['menunggu'] > 0 || $statistikApproval['ditolak'] > 0)
                <form method="POST" action="{{ route('guru.nilai.approve-wali') }}" onsubmit="return confirm('Approve seluruh nilai kelas ini agar langsung tampil di aplikasi PWA Wali Murid?')">
                    @csrf
                    <input type="hidden" name="kelas_id" value="{{ $kelasId }}">
                    <input type="hidden" name="aksi" value="setujui_semua">
                    <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-sm transition whitespace-nowrap">
                        ✓ Approve Semua Nilai Kelas
                    </button>
                </form>
            @endif
        </div>

        <a href="{{ route('guru.nilai.rekap-wali', ['kelas_id' => $kelasId, 'status_filter' => $statusFilter === 'menunggu' ? null : 'menunggu']) }}"
           class="bg-amber-50 hover:bg-amber-100/80 p-4 rounded-xl border shadow-sm flex items-center justify-between transition cursor-pointer {{ $statusFilter === 'menunggu' ? 'border-amber-500 ring-2 ring-amber-400' : 'border-amber-200' }}">
            <div>
                <p class="text-[11px] font-semibold text-amber-800 uppercase">Menunggu Approve</p>
                <h3 class="text-2xl font-bold text-amber-700 mt-0.5">{{ $statistikApproval['menunggu'] }}</h3>
                <span class="text-[10px] text-amber-700 font-medium">{{ $statusFilter === 'menunggu' ? '✓ Sedang difilter (Klik untuk reset)' : 'Klik untuk lihat daftar' }}</span>
            </div>
            <span class="text-xs font-bold text-amber-700 bg-amber-100 px-2.5 py-1 rounded-full">Pending</span>
        </a>

        <a href="{{ route('guru.nilai.rekap-wali', ['kelas_id' => $kelasId, 'status_filter' => $statusFilter === 'disetujui' ? null : 'disetujui']) }}"
           class="bg-emerald-50 hover:bg-emerald-100/80 p-4 rounded-xl border shadow-sm flex items-center justify-between transition cursor-pointer {{ $statusFilter === 'disetujui' ? 'border-emerald-500 ring-2 ring-emerald-400' : 'border-emerald-200' }}">
            <div>
                <p class="text-[11px] font-semibold text-emerald-800 uppercase">Sudah Di-Approve</p>
                <h3 class="text-2xl font-bold text-emerald-700 mt-0.5">{{ $statistikApproval['disetujui'] }}</h3>
                <span class="text-[10px] text-emerald-700 font-medium">{{ $statusFilter === 'disetujui' ? '✓ Sedang difilter (Klik untuk reset)' : 'Klik untuk lihat daftar' }}</span>
            </div>
            <span class="text-xs font-bold text-emerald-700 bg-emerald-100 px-2.5 py-1 rounded-full">Tampil di Wali</span>
        </a>
    </div>

    @if($statusFilter)
        <div class="mb-4 px-4 py-2.5 bg-white border border-gray-200 rounded-xl flex items-center justify-between text-xs shadow-sm">
            <span>
                Menampilkan nilai dengan status:
                <strong class="uppercase {{ $statusFilter === 'menunggu' ? 'text-amber-700' : ($statusFilter === 'disetujui' ? 'text-emerald-700' : 'text-rose-700') }}">
                    {{ $statusFilter }}
                </strong>
            </span>
            <a href="{{ route('guru.nilai.rekap-wali', ['kelas_id' => $kelasId]) }}" class="text-teal-700 font-bold hover:underline">
                Tampilkan Semua Nilai &rarr;
            </a>
        </div>
    @endif

    <!-- Daftar Hasil Belajar Per Siswa -->
    <div class="space-y-4">
        @php $adaTampil = false; @endphp
        @forelse($daftarSiswa as $idx => $s)
            @php
                $daftarNilaiSiswa = $nilaiPerSiswa->get($s->id, collect());
                if ($statusFilter && $daftarNilaiSiswa->isEmpty()) {
                    continue;
                }
                $adaTampil = true;
                $jumlahMenunggu = $daftarNilaiSiswa->where('status_persetujuan', 'menunggu')->count();
            @endphp
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h4 class="font-bold text-sm text-gray-800">{{ $idx + 1 }}. {{ $s->nama_lengkap }}</h4>
                        <span class="text-[11px] text-gray-500 font-mono">NISN: {{ $s->nisn }} &bull; Total Nilai Tercatat: {{ $daftarNilaiSiswa->count() }}</span>
                    </div>

                    @if($daftarNilaiSiswa->isNotEmpty() && $jumlahMenunggu > 0)
                        <form method="POST" action="{{ route('guru.nilai.approve-wali') }}">
                            @csrf
                            <input type="hidden" name="kelas_id" value="{{ $kelasId }}">
                            <input type="hidden" name="siswa_id" value="{{ $s->id }}">
                            <input type="hidden" name="aksi" value="setujui_siswa">
                            <button type="submit" class="px-3 py-1.5 bg-teal-600 hover:bg-teal-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                ✓ Approve Nilai {{ $s->nama_panggilan ?? $s->nama_lengkap }} ({{ $jumlahMenunggu }})
                            </button>
                        </form>
                    @elseif($daftarNilaiSiswa->isNotEmpty())
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                            ✓ Semua Nilai Sudah Disetujui
                        </span>
                    @endif
                </div>

                @if($daftarNilaiSiswa->isEmpty())
                    <p class="p-4 text-xs text-gray-400 italic text-center">Belum ada nilai dari Guru Mata Pelajaran untuk siswa ini.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-white border-b text-gray-500 uppercase text-[10px]">
                                <tr>
                                    <th class="px-4 py-2">Mata Pelajaran</th>
                                    <th class="px-4 py-2">Guru Pengampu</th>
                                    <th class="px-4 py-2 text-center">Jenis</th>
                                    <th class="px-4 py-2 text-center">Nilai</th>
                                    <th class="px-4 py-2 text-center">Status Approval</th>
                                    <th class="px-4 py-2 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($daftarNilaiSiswa as $n)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-2.5 font-semibold text-gray-800">{{ $n->mataPelajaran?->nama_mapel }}</td>
                                        <td class="px-4 py-2.5 text-gray-600">{{ $n->guru?->nama_gelar ?? '-' }}</td>
                                        <td class="px-4 py-2.5 text-center uppercase font-mono font-bold text-gray-600">{{ $n->jenis_nilai }}</td>
                                        <td class="px-4 py-2.5 text-center font-mono font-bold text-sm {{ $n->nilai_angka >= ($n->mataPelajaran?->kkm ?? 75) ? 'text-emerald-700' : 'text-rose-600' }}">
                                            {{ number_format($n->nilai_angka, 1) }}
                                        </td>
                                        <td class="px-4 py-2.5 text-center">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase
                                                {{ $n->status_persetujuan === 'disetujui' ? 'bg-emerald-100 text-emerald-800' :
                                                   ($n->status_persetujuan === 'ditolak' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                                {{ $n->status_persetujuan }}
                                            </span>
                                            @if($n->status_persetujuan === 'ditolak' && $n->catatan_revisi)
                                                <span class="block text-[10px] text-rose-600 italic mt-0.5">{{ $n->catatan_revisi }}</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2.5 text-right" x-data="{ openTolak: false }">
                                            <div class="flex items-center justify-end gap-2">
                                                @if($n->status_persetujuan !== 'disetujui')
                                                    <form method="POST" action="{{ route('guru.nilai.approve-wali') }}">
                                                        @csrf
                                                        <input type="hidden" name="kelas_id" value="{{ $kelasId }}">
                                                        <input type="hidden" name="nilai_id" value="{{ $n->id }}">
                                                        <input type="hidden" name="aksi" value="setujui_satu">
                                                        <button type="submit" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold transition">
                                                            ✓ Approve
                                                        </button>
                                                    </form>
                                                @endif
                                                @if($n->status_persetujuan !== 'ditolak')
                                                    <button type="button" @click="openTolak = !openTolak" class="text-[11px] text-rose-600 hover:underline font-semibold">
                                                        Minta Revisi
                                                    </button>
                                                @endif
                                            </div>
                                            @if($n->status_persetujuan !== 'ditolak')
                                                <form x-show="openTolak" x-cloak method="POST" action="{{ route('guru.nilai.approve-wali') }}" class="mt-2 flex items-center justify-end gap-1.5">
                                                    @csrf
                                                    <input type="hidden" name="kelas_id" value="{{ $kelasId }}">
                                                    <input type="hidden" name="nilai_id" value="{{ $n->id }}">
                                                    <input type="hidden" name="aksi" value="tolak_nilai">
                                                    <input type="text" name="catatan_revisi" required placeholder="Alasan revisi..." class="text-[11px] rounded border-gray-300 py-1 px-2 w-40">
                                                    <button type="submit" class="px-2 py-1 bg-rose-600 text-white rounded text-[10px] font-bold">Kirim</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @empty
            <div class="bg-white p-8 rounded-xl border border-gray-200 text-center text-xs text-gray-400 italic">
                Tidak ada siswa yang terdaftar di kelas ini.
            </div>
        @endforelse

        @if($statusFilter && !$adaTampil)
            <div class="bg-white p-8 rounded-xl border border-gray-200 text-center text-xs text-gray-500">
                Tidak ada nilai dengan status <strong class="uppercase">{{ $statusFilter }}</strong> pada kelas ini.
                <a href="{{ route('guru.nilai.rekap-wali', ['kelas_id' => $kelasId]) }}" class="text-teal-700 font-bold hover:underline ml-1">Tampilkan Semua</a>
            </div>
        @endif
    </div>
</x-dynamic-component>
