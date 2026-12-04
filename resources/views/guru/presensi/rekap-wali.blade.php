<x-dynamic-component :component="'layouts.guru'">
    <x-slot name="header">Rekap Absensi Terintegrasi Wali Kelas</x-slot>

    <!-- Info Tahun Ajaran & Integrasi Otomatis -->
    <div class="bg-teal-50 border border-teal-200 text-teal-900 rounded-xl px-4 py-2.5 mb-4 flex flex-col sm:flex-row sm:items-center justify-between text-xs gap-2">
        <div class="flex items-center space-x-2">
            <span class="w-2 h-2 rounded-full bg-teal-600 animate-pulse"></span>
            <span>Tahun Ajaran Aktif: <strong class="font-bold text-teal-950">{{ $taAktif?->nama ?? '2026/2027' }}</strong> &bull; Semester: <strong class="font-bold text-teal-950 capitalize">{{ $semAktif?->semester ?? 'Ganjil' }}</strong></span>
        </div>
        <span class="text-[11px] text-teal-700 font-medium">Data otomatis terhimpun dari seluruh Guru Mata Pelajaran & Pos Piket</span>
    </div>

    <!-- Filter Kelas & Tanggal -->
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm mb-6 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <form method="GET" action="{{ route('guru.presensi.rekap-wali') }}" class="flex flex-wrap items-center gap-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Rombel Kelas</label>
                <select name="kelas_id" onchange="this.form.submit()" class="text-xs rounded-lg border-gray-300 focus:ring-teal-500 focus:border-teal-500 font-semibold text-gray-800">
                    @foreach($daftarKelas as $k)
                        <option value="{{ $k->id }}" {{ $k->id == $kelasId ? 'selected' : '' }}>
                            {{ $k->nama_kelas }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Tanggal</label>
                <input type="date" name="tanggal" value="{{ $tanggal }}" onchange="this.form.submit()"
                       class="text-xs rounded-lg border-gray-300 focus:ring-teal-500 focus:border-teal-500 font-mono">
            </div>
        </form>

        <a href="{{ route('guru.presensi.index', ['kelas_id' => $kelasId, 'tanggal' => $tanggal]) }}"
           class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
            + Input Absensi Mapel
        </a>
    </div>

    <!-- Daftar Mapel yang Sudah Mengisi Absen Hari Ini -->
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm mb-6 text-xs">
        <span class="font-bold text-gray-700 block mb-2">Mata Pelajaran yang Sudah Mengisi Absensi ({{ \Carbon\Carbon::parse($tanggal)->isoFormat('dddd, D MMMM Y') }}):</span>
        @if($mapelTercatat->isEmpty())
            <p class="text-gray-400 italic">Belum ada Guru Mata Pelajaran yang menginput absensi pada tanggal ini.</p>
        @else
            <div class="flex flex-wrap gap-2">
                @foreach($mapelTercatat as $mp)
                    <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold">
                        ✓ {{ $mp->nama_mapel }}
                    </span>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Tabel Integrasi Presensi Siswa Lintas Mapel -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-gray-50 border-b text-gray-600 font-semibold uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-3">No</th>
                        <th class="px-4 py-3">Nama Siswa / NISN</th>
                        <th class="px-4 py-3">Rincian Kehadiran Per Mata Pelajaran</th>
                        <th class="px-4 py-3 text-center">Ringkasan Hari Ini</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($daftarSiswa as $idx => $s)
                        @php
                            $catatanSiswa = $presensiPerSiswa->get($s->id, collect());
                            $adaAlpa = $catatanSiswa->contains('status', 'alpa');
                            $adaSakit = $catatanSiswa->contains('status', 'sakit');
                            $adaIzin = $catatanSiswa->contains('status', 'izin');
                            $adaPulang = $catatanSiswa->contains('status', 'pulang_awal');
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono text-gray-500">{{ $idx + 1 }}</td>
                            <td class="px-4 py-3">
                                <span class="font-bold text-gray-800 block">{{ $s->nama_lengkap }}</span>
                                <span class="text-[11px] text-gray-400 font-mono">NISN: {{ $s->nisn }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @if($catatanSiswa->isEmpty())
                                    <span class="text-gray-400 italic">Belum ada catatan absensi</span>
                                @else
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($catatanSiswa as $c)
                                            <span class="px-2 py-1 rounded-lg border text-[11px] font-medium
                                                {{ $c->status === 'hadir' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' :
                                                   ($c->status === 'izin' ? 'bg-blue-50 border-blue-200 text-blue-800' :
                                                   ($c->status === 'sakit' ? 'bg-amber-50 border-amber-200 text-amber-800' :
                                                   ($c->status === 'pulang_awal' ? 'bg-purple-50 border-purple-200 text-purple-800' : 'bg-rose-50 border-rose-200 text-rose-800'))) }}">
                                                <strong>{{ $c->mataPelajaran?->nama_mapel ?? 'Wali Kelas / Piket' }}:</strong>
                                                {{ ucfirst(str_replace('_', ' ', $c->status)) }}
                                                @if($c->guru)
                                                    <span class="text-[10px] opacity-75">({{ $c->guru->nama_lengkap }})</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($catatanSiswa->isEmpty())
                                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-gray-100 text-gray-500 font-semibold">Belum Absen</span>
                                @elseif($adaPulang)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] bg-purple-100 text-purple-800 font-bold uppercase">Pulang Awal</span>
                                @elseif($adaAlpa)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] bg-rose-100 text-rose-800 font-bold uppercase">Ada Alpa</span>
                                @elseif($adaSakit)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] bg-amber-100 text-amber-800 font-bold uppercase">Sakit</span>
                                @elseif($adaIzin)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] bg-blue-100 text-blue-800 font-bold uppercase">Izin</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] bg-emerald-100 text-emerald-800 font-bold uppercase">Hadir Penuh</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-gray-400 italic">Tidak ada siswa terdaftar di kelas ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-dynamic-component>
