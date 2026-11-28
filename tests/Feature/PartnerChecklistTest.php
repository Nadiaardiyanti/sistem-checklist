<?php

use App\Models\ChecklistProposal;
use App\Models\Company;
use App\Models\ChecklistTemplateItem;
use App\Models\ChecklistTemplateRemoval;
use App\Models\Inspection;
use App\Models\Partner;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\ChecklistTemplate;
use Carbon\Carbon;

function buatMitra(array $override = []): Partner
{
    return Partner::create(array_merge([
        'partner_name' => 'PT Mitra Satu',
        'brand' => 'Kopi Satu',
        'room_code' => 'FB-01-02',
        'category' => 'F&B',
        'location' => 'Area keberangkatan, lantai 2',
        'terminal' => 'Domestic',
        'contract_start' => now()->subMonths(6)->toDateString(),
        'contract_end' => now()->addMonths(6)->toDateString(),
    ], $override));
}

function dataInspeksi(Partner $partner, array $override = []): array
{
    return array_merge([
        'partner_id' => $partner->id,
        'period' => now()->format('Y-m'),
        'inspection_type' => 'Inspeksi Rutin Bulanan',
        'inspector_name' => 'Budi',
    ], $override);
}

// ---------- Status kontrak mitra (dihitung otomatis) ----------

test('status mitra dihitung otomatis dari masa kontrak', function () {
    Carbon::setTestNow('2026-11-26 10:00:00');

    $aktif = buatMitra(['room_code' => 'A', 'contract_start' => '2026-01-01', 'contract_end' => '2027-06-30']);
    $segera = buatMitra(['room_code' => 'B', 'contract_start' => '2026-01-01', 'contract_end' => '2026-12-10']);
    $berakhir = buatMitra(['room_code' => 'C', 'contract_start' => '2025-01-01', 'contract_end' => '2026-10-31']);
    $belum = buatMitra(['room_code' => 'D', 'contract_start' => '2027-01-01', 'contract_end' => '2027-12-31']);
    $nonaktif = buatMitra(['room_code' => 'E', 'contract_start' => '2026-01-01', 'contract_end' => '2027-06-30']);
    $nonaktif->forceFill(['archived_at' => now()])->save();

    expect($aktif->statusKey())->toBe('aktif');
    expect($segera->statusKey())->toBe('akan_berakhir');
    expect($berakhir->statusKey())->toBe('berakhir');
    expect($belum->statusKey())->toBe('belum_mulai');
    expect($nonaktif->statusKey())->toBe('nonaktif');

    Carbon::setTestNow();
});

test('mitra yang kontraknya berakhir tetap tampil di daftar sebagai riwayat', function () {
    $admin = User::factory()->admin()->create();
    buatMitra([
        'partner_name' => 'PT Sudah Berakhir',
        'room_code' => 'X1',
        'contract_start' => now()->subYear()->toDateString(),
        'contract_end' => now()->subDays(10)->toDateString(),
    ]);

    $this->actingAs($admin)->get('/partners')
        ->assertOk()
        ->assertSee('PT Sudah Berakhir')
        ->assertSee('Berakhir');
});

// ---------- Hak akses master mitra ----------

test('hanya admin yang bisa menambah, mengubah, menonaktifkan, dan menghapus mitra', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra();

    $this->actingAs($inspector)->get('/partners')->assertOk();
    $this->actingAs($inspector)->get('/partners/create')->assertForbidden();
    $this->actingAs($inspector)->post('/partners', [])->assertForbidden();
    $this->actingAs($inspector)->put("/partners/{$mitra->id}", [])->assertForbidden();
    $this->actingAs($inspector)->patch("/partners/{$mitra->id}/archive")->assertForbidden();
    $this->actingAs($inspector)->delete("/partners/{$mitra->id}")->assertForbidden();

    expect(Partner::count())->toBe(1);
});

test('admin menambah mitra dan kejadiannya tercatat', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post('/partners', [
        'partner_name' => 'PT Baru',
        'brand' => 'Brand Baru',
        'room_code' => 'FB-01-09',
        'category' => 'F&B',
        'location' => 'Lantai 1',
        'terminal' => 'International',
        'contract_start' => '2026-01-01',
        'contract_end' => '2027-01-01',
    ])->assertRedirect(route('companies.show', Company::where('name', 'PT Baru')->first()));

    expect(Partner::where('partner_name', 'PT Baru')->exists())->toBeTrue();
    expect(SecurityEvent::where('event', 'partner_created')->exists())->toBeTrue();
});

test('tanggal berakhir kontrak tidak boleh sebelum tanggal mulai', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post('/partners', [
        'partner_name' => 'PT Salah',
        'brand' => 'B',
        'room_code' => 'FB-01-01',
        'category' => 'F&B',
        'location' => 'L',
        'terminal' => 'Domestic',
        'contract_start' => '2026-06-01',
        'contract_end' => '2026-05-01',
    ])->assertSessionHasErrors('contract_end');

    expect(Partner::count())->toBe(0);
});

// ---------- Hapus vs nonaktifkan ----------

test('mitra tanpa inspeksi bisa dihapus permanen', function () {
    $admin = User::factory()->admin()->create();
    $mitra = buatMitra();

    $this->actingAs($admin)->delete("/partners/{$mitra->id}")->assertRedirect('/partners');

    expect(Partner::count())->toBe(0);
    expect(SecurityEvent::where('event', 'partner_deleted')->exists())->toBeTrue();
});

test('mitra yang sudah punya inspeksi tidak bisa dihapus tetapi bisa dinonaktifkan', function () {
    $admin = User::factory()->admin()->create();
    $mitra = buatMitra();

    $this->actingAs($admin)->post('/inspections', dataInspeksi($mitra))->assertRedirect();

    $this->actingAs($admin)->delete("/partners/{$mitra->id}")
        ->assertSessionHas('error');
    expect(Partner::count())->toBe(1);

    $this->actingAs($admin)->patch("/partners/{$mitra->id}/archive")->assertRedirect();
    expect($mitra->fresh()->isArchived())->toBeTrue();
    // Riwayat inspeksi tetap ada.
    expect(Inspection::where('partner_id', $mitra->id)->count())->toBe(1);

    $this->actingAs($admin)->patch("/partners/{$mitra->id}/restore")->assertRedirect();
    expect($mitra->fresh()->isArchived())->toBeFalse();
});

// ---------- Inspeksi per mitra per bulan ----------

test('inspeksi dibuat dari mitra: identitas gerai disalin dan checklist terbentuk', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra();

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra, [
        // Identitas yang dikirim manual harus diabaikan.
        'partner_name' => 'DIPALSUKAN',
        'brand' => 'DIPALSUKAN',
    ]))->assertRedirect('/inspections');

    $inspection = Inspection::firstOrFail();

    expect($inspection->partner_id)->toBe($mitra->id);
    expect($inspection->period)->toBe(now()->format('Y-m'));
    expect($inspection->partner_name)->toBe('PT Mitra Satu');
    expect($inspection->brand)->toBe('Kopi Satu');
    expect($inspection->room_code)->toBe('FB-01-02');
    expect($inspection->terminal)->toBe('Domestic');
    expect($inspection->created_by)->toBe($inspector->id);

    $jumlahTemplate = collect(ChecklistTemplate::sections())->sum(fn ($s) => count($s['items']));
    expect($inspection->checklistItems()->count())->toBe($jumlahTemplate);
});

test('satu mitra hanya boleh diinspeksi satu kali per bulan', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra();

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra))->assertRedirect('/inspections');
    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra))
        ->assertSessionHasErrors('partner_id');

    expect(Inspection::count())->toBe(1);
});

test('mitra yang sama boleh diinspeksi lagi di bulan berikutnya', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra();

    $bulanLalu = now()->startOfMonth()->subMonth()->format('Y-m');

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra))->assertRedirect('/inspections');
    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra, ['period' => $bulanLalu]))
        ->assertRedirect('/inspections');

    expect(Inspection::count())->toBe(2);
});

test('mitra yang kontraknya sudah berakhir tidak bisa diinspeksi', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra([
        'contract_start' => now()->subYear()->toDateString(),
        'contract_end' => now()->subMonths(3)->toDateString(),
    ]);

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra))
        ->assertSessionHasErrors('partner_id');

    expect(Inspection::count())->toBe(0);
});

test('mitra nonaktif tidak bisa diinspeksi', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra();
    $mitra->forceFill(['archived_at' => now()])->save();

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra))
        ->assertSessionHasErrors('partner_id');
});

test('bulan inspeksi hanya bulan ini atau bulan lalu', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra();

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra, [
        'period' => now()->addMonths(2)->format('Y-m'),
    ]))->assertSessionHasErrors('period');
});

test('pilihan mitra pada form hanya memuat mitra yang aktif', function () {
    $inspector = User::factory()->create();
    buatMitra(['partner_name' => 'PT Aktif Sekali', 'room_code' => 'A1']);
    buatMitra([
        'partner_name' => 'PT Kontrak Habis',
        'room_code' => 'A2',
        'contract_start' => now()->subYear()->toDateString(),
        'contract_end' => now()->subMonths(2)->toDateString(),
    ]);

    $this->actingAs($inspector)->get('/inspections/create')
        ->assertOk()
        ->assertSee('PT Aktif Sekali')
        ->assertDontSee('PT Kontrak Habis');
});

test('identitas gerai pada inspeksi tidak berubah walau data mitra diubah', function () {
    $admin = User::factory()->admin()->create();
    $mitra = buatMitra();

    $this->actingAs($admin)->post('/inspections', dataInspeksi($mitra))->assertRedirect();

    $this->actingAs($admin)->put("/partners/{$mitra->id}", [
        'partner_name' => 'PT Nama Baru',
        'brand' => 'Kopi Satu',
        'room_code' => 'FB-01-02',
        'category' => 'F&B',
        'location' => 'Area baru',
        'terminal' => 'Domestic',
        'contract_start' => $mitra->contract_start->toDateString(),
        'contract_end' => $mitra->contract_end->toDateString(),
    ])->assertRedirect();

    expect(Inspection::first()->partner_name)->toBe('PT Mitra Satu');
});

test('rekap bulanan menampilkan mitra yang sudah dan belum diinspeksi', function () {
    $inspector = User::factory()->create();
    $sudah = buatMitra(['partner_name' => 'PT Sudah Dicek', 'room_code' => 'S1']);
    buatMitra(['partner_name' => 'PT Belum Dicek', 'room_code' => 'S2']);

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($sudah))->assertRedirect();

    $this->actingAs($inspector)->get('/inspections/monthly')
        ->assertOk()
        ->assertSee('PT Sudah Dicek')
        ->assertSee('PT Belum Dicek')
        ->assertSee('Belum diinspeksi');
});

// ---------- Persetujuan checklist oleh Admin ----------

function inspeksiUntuk(User $user): Inspection
{
    $mitra = buatMitra(['room_code' => 'K' . random_int(100, 999)]);

    test()->actingAs($user)->post('/inspections', dataInspeksi($mitra))->assertRedirect();

    return Inspection::where('partner_id', $mitra->id)->firstOrFail();
}

test('inspector tidak bisa menambah checklist langsung, hanya mengusulkan', function () {
    $inspector = User::factory()->create();
    $inspection = inspeksiUntuk($inspector);
    $sebelum = $inspection->checklistItems()->count();

    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'C',
        'criteria' => 'Kriteria usulan baru',
    ])->assertRedirect();

    // Checklist inspeksi dan template belum berubah.
    expect($inspection->checklistItems()->count())->toBe($sebelum);
    expect(ChecklistTemplateItem::count())->toBe(0);

    $proposal = ChecklistProposal::firstOrFail();
    expect($proposal->status)->toBe('menunggu');
    expect($proposal->proposed_by)->toBe($inspector->id);
});

test('rute lama tambah kriteria langsung sudah tidak ada', function () {
    $inspector = User::factory()->create();
    $inspection = inspeksiUntuk($inspector);

    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-items", [
        'section_code' => 'C',
        'criteria' => 'Coba menyelundup',
    ])->assertNotFound();
});

test('admin menyetujui usulan: masuk template dan inspeksi asal', function () {
    $admin = User::factory()->admin()->create();
    $inspector = User::factory()->create();
    $inspection = inspeksiUntuk($inspector);
    $sebelum = $inspection->checklistItems()->count();

    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'C',
        'criteria' => 'Kriteria usulan baru',
    ]);

    $proposal = ChecklistProposal::firstOrFail();

    $this->actingAs($admin)->post("/checklist-proposals/{$proposal->id}/approve")->assertRedirect();

    expect($proposal->fresh()->status)->toBe('disetujui');
    expect($proposal->fresh()->decided_by)->toBe($admin->id);
    expect(ChecklistTemplateItem::where('criteria', 'Kriteria usulan baru')->exists())->toBeTrue();
    expect($inspection->checklistItems()->count())->toBe($sebelum + 1);
    expect(SecurityEvent::where('event', 'checklist_approved')->exists())->toBeTrue();

    // Inspeksi berikutnya otomatis memuat kriteria yang sudah disetujui.
    $mitraLain = buatMitra(['room_code' => 'LAIN-1']);
    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitraLain))->assertRedirect();
    $baru = Inspection::where('partner_id', $mitraLain->id)->firstOrFail();
    expect($baru->checklistItems()->where('criteria', 'Kriteria usulan baru')->exists())->toBeTrue();
});

test('admin menolak usulan dengan alasan dan template tidak berubah', function () {
    $admin = User::factory()->admin()->create();
    $inspector = User::factory()->create();
    $inspection = inspeksiUntuk($inspector);

    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'A',
        'criteria' => 'Usulan yang ditolak',
    ]);
    $proposal = ChecklistProposal::firstOrFail();

    // Alasan wajib diisi.
    $this->actingAs($admin)->post("/checklist-proposals/{$proposal->id}/reject", [])
        ->assertSessionHasErrors('decision_note');

    $this->actingAs($admin)->post("/checklist-proposals/{$proposal->id}/reject", [
        'decision_note' => 'Sudah tercakup di kriteria A1',
    ])->assertRedirect();

    expect($proposal->fresh()->status)->toBe('ditolak');
    expect(ChecklistTemplateItem::count())->toBe(0);
});

test('inspector tidak bisa menyetujui atau menolak usulan', function () {
    $inspector = User::factory()->create();
    $inspection = inspeksiUntuk($inspector);

    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'C',
        'criteria' => 'Mau menyetujui sendiri',
    ]);
    $proposal = ChecklistProposal::firstOrFail();

    $this->actingAs($inspector)->post("/checklist-proposals/{$proposal->id}/approve")->assertForbidden();
    $this->actingAs($inspector)->post("/checklist-proposals/{$proposal->id}/reject", ['decision_note' => 'x'])->assertForbidden();

    expect($proposal->fresh()->status)->toBe('menunggu');
});

test('usulan yang sudah diputuskan tidak bisa diputuskan ulang', function () {
    $admin = User::factory()->admin()->create();
    $inspector = User::factory()->create();
    $inspection = inspeksiUntuk($inspector);

    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'C',
        'criteria' => 'Sekali saja',
    ]);
    $proposal = ChecklistProposal::firstOrFail();

    $this->actingAs($admin)->post("/checklist-proposals/{$proposal->id}/approve");
    $this->actingAs($admin)->post("/checklist-proposals/{$proposal->id}/approve")
        ->assertSessionHas('error');

    expect(ChecklistTemplateItem::count())->toBe(1);
});

test('usulan bagian baru: kode tidak boleh bentrok dan ada di template setelah disetujui', function () {
    $admin = User::factory()->admin()->create();
    $inspector = User::factory()->create();
    $inspection = inspeksiUntuk($inspector);

    // Kode A sudah dipakai.
    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'section',
        'section_code' => 'A',
        'section_name' => 'Bagian Bentrok',
        'criteria' => 'x',
    ])->assertSessionHasErrors('section_code');

    $this->actingAs($inspector)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'section',
        'section_code' => 'L',
        'section_name' => 'Keamanan Data',
        'criteria' => 'Data pelanggan disimpan aman',
    ])->assertRedirect();

    $proposal = ChecklistProposal::firstOrFail();
    expect(ChecklistTemplate::section('L'))->toBeNull();

    $this->actingAs($admin)->post("/checklist-proposals/{$proposal->id}/approve")->assertRedirect();

    $section = ChecklistTemplate::section('L');
    expect($section['name'])->toBe('KEAMANAN DATA');
    expect($section['items'][0]['code'])->toBe('L1');
});

test('usulan admin langsung disetujui', function () {
    $admin = User::factory()->admin()->create();
    $inspection = inspeksiUntuk($admin);

    $this->actingAs($admin)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'B',
        'criteria' => 'Ditambah admin',
    ])->assertRedirect();

    expect(ChecklistProposal::first()->status)->toBe('disetujui');
    expect(ChecklistTemplateItem::where('criteria', 'Ditambah admin')->exists())->toBeTrue();
});

test('inspector hanya melihat usulannya sendiri', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $inspeksiA = inspeksiUntuk($a);

    $this->actingAs($a)->post("/inspections/{$inspeksiA->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'C',
        'criteria' => 'Usulan milik A',
    ]);

    $this->actingAs($a)->get('/checklist-proposals')->assertOk()->assertSee('Usulan milik A');
    $this->actingAs($b)->get('/checklist-proposals')->assertOk()->assertDontSee('Usulan milik A');
});

test('inspector tidak bisa mengusulkan untuk inspeksi milik orang lain', function () {
    $pemilik = User::factory()->create();
    $lain = User::factory()->create();
    $inspection = inspeksiUntuk($pemilik);

    $this->actingAs($lain)->post("/inspections/{$inspection->id}/checklist-proposals", [
        'type' => 'criteria',
        'section_code' => 'C',
        'criteria' => 'Bukan inspeksi saya',
    ])->assertForbidden();
});

// ---------- Impor mitra dari CSV ----------

function berkasCsv(string $isi): Illuminate\Http\UploadedFile
{
    return Illuminate\Http\UploadedFile::fake()->createWithContent('mitra.csv', $isi);
}

test('hanya admin yang bisa mengimpor mitra', function () {
    $inspector = User::factory()->create();

    $this->actingAs($inspector)->get('/partners/import')->assertForbidden();
    $this->actingAs($inspector)->post('/partners/import', [])->assertForbidden();
});

test('admin mengimpor banyak mitra dari CSV titik koma', function () {
    $admin = User::factory()->admin()->create();

    $csv = "Nama Mitra;Brand;Kode Ruangan;Kategori;Lokasi;Terminal;Kontrak Mulai;Kontrak Berakhir\n"
        . "PT A;Brand A;FB-01-01;Food & Beverages (F&B);Lantai 1;Domestic;01/01/2026;31/12/2027\n"
        . "PT B;Brand B;RT-21-02;;Lantai 2;International;2026-03-01;2028-02-29\n";

    $this->actingAs($admin)->post('/partners/import', ['file' => berkasCsv($csv)])
        ->assertRedirect('/partners')
        ->assertSessionHas('success');

    expect(Partner::count())->toBe(2);
    expect(Partner::where('brand', 'Brand B')->first()->terminal)->toBe('International');
    expect(Partner::where('brand', 'Brand A')->first()->category)->toBe('F&B');
    expect(Partner::where('brand', 'Brand B')->first()->category)->toBe('Retail'); // ditebak dari kode RT-
    expect(SecurityEvent::where('event', 'partner_imported')->exists())->toBeTrue();
});

test('impor semua-atau-tidak-sama-sekali: satu baris salah membatalkan semuanya', function () {
    $admin = User::factory()->admin()->create();

    $csv = "Nama Mitra;Brand;Kode Ruangan;Lokasi;Terminal;Kontrak Mulai;Kontrak Berakhir\n"
        . "PT A;Brand A;FB-01-01;Lantai 1;Domestic;01/01/2026;31/12/2027\n"
        . "PT B;Brand B;FB-01-02;Lantai 2;Terminal Z;01/01/2026;31/12/2027\n";

    $this->actingAs($admin)->post('/partners/import', ['file' => berkasCsv($csv)])
        ->assertSessionHas('import_errors');

    expect(Partner::count())->toBe(0);
});

test('impor ulang memperbarui mitra yang sudah ada, bukan menggandakan', function () {
    $admin = User::factory()->admin()->create();

    $csv = fn (string $akhir) => "Nama Mitra;Brand;Kode Ruangan;Lokasi;Terminal;Kontrak Mulai;Kontrak Berakhir\n"
        . "PT A;Brand A;FB-01-01;Lantai 1;Domestic;01/01/2026;{$akhir}\n";

    $this->actingAs($admin)->post('/partners/import', ['file' => berkasCsv($csv('31/12/2026'))]);
    $this->actingAs($admin)->post('/partners/import', ['file' => berkasCsv($csv('31/12/2028'))]);

    expect(Partner::count())->toBe(1);
    expect(Partner::first()->contract_end->toDateString())->toBe('2028-12-31');
});

test('templat CSV bisa diunduh dan langsung bisa diimpor', function () {
    $admin = User::factory()->admin()->create();

    $templat = $this->actingAs($admin)->get('/partners/import/template');
    $templat->assertOk();

    $this->actingAs($admin)->post('/partners/import', ['file' => berkasCsv($templat->getContent())])
        ->assertRedirect('/partners');

    expect(Partner::count())->toBe(2);
});

// ---------- Kategori baku mitra ----------

test('kategori mitra harus salah satu dari daftar baku', function () {
    $admin = User::factory()->admin()->create();

    $data = [
        'partner_name' => 'PT Kategori',
        'brand' => 'Brand K',
        'room_code' => 'FB-01-03',
        'location' => 'Lantai 1',
        'terminal' => 'Domestic',
        'contract_start' => '2026-01-01',
        'contract_end' => '2027-01-01',
    ];

    $this->actingAs($admin)->post('/partners', $data + ['category' => 'Oleh-oleh'])
        ->assertSessionHasErrors('category');
    $this->actingAs($admin)->post('/partners', $data)
        ->assertSessionHasErrors('category');
    $this->actingAs($admin)->post('/partners', $data + ['category' => 'Duty Free'])
        ->assertRedirect();

    expect(Partner::count())->toBe(1);
});

test('impor menolak kategori tidak dikenal dan kode ruangan yang tidak bisa menebak kategori', function () {
    $admin = User::factory()->admin()->create();

    $csv = "Nama Mitra;Brand;Kode Ruangan;Kategori;Lokasi;Terminal;Kontrak Mulai;Kontrak Berakhir\n"
        . "PT A;Brand A;FB-01-01;Oleh-oleh;L;Domestic;01/01/2026;31/12/2027\n"
        . "PT B;Brand B;XX-01-02;;L;Domestic;01/01/2026;31/12/2027\n";

    $this->actingAs($admin)->post('/partners/import', ['file' => berkasCsv($csv)])
        ->assertSessionHas('import_errors');

    expect(Partner::count())->toBe(0);
});

// ---------- Rekap tahunan 12 bulan ----------

test('rekap tahunan menyesuaikan masa kontrak per bulan', function () {
    Carbon::setTestNow('2026-11-15 10:00:00');

    $mitra = buatMitra([
        'room_code' => 'RT-01-01',
        'contract_start' => '2026-03-10',
        'contract_end' => '2027-03-09',
    ]);
    Inspection::create([
        'partner_id' => $mitra->id, 'period' => '2026-04',
        'partner_name' => 'x', 'brand' => 'x', 'location' => 'x',
        'inspection_date' => '2026-04-10', 'inspector_name' => 'i',
    ]);

    $states = collect($mitra->monthStates(2026, ['2026-04' => true]))->pluck('state', 'month');

    expect($states[1])->toBe('luar');        // sebelum kontrak
    expect($states[2])->toBe('luar');
    expect($states[3])->toBe('terlewat');    // kontrak mulai 10 Maret, belum diinspeksi
    expect($states[4])->toBe('sudah');
    expect($states[10])->toBe('terlewat');
    expect($states[11])->toBe('berjalan');   // bulan ini
    expect($states[12])->toBe('akan');       // masih akan datang

    // Tahun berikutnya: hanya Jan-Mar 2027 dalam kontrak.
    $next = collect($mitra->monthStates(2027, []))->pluck('state', 'month');
    expect($next[1])->toBe('akan');
    expect($next[3])->toBe('akan');
    expect($next[4])->toBe('luar');

    Carbon::setTestNow();
});

test('halaman rekap tahunan dan detail mitra menampilkan 12 bulan', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra(['partner_name' => 'PT Rekap Tahunan', 'room_code' => 'RT-02-02']);

    $this->actingAs($inspector)->get('/inspections/yearly')
        ->assertOk()
        ->assertSee('PT Rekap Tahunan')
        ->assertSee('Des');

    $this->actingAs($inspector)->get("/partners/{$mitra->id}")
        ->assertOk()
        ->assertSee('Inspeksi per Bulan');
});

test('bulan inspeksi bisa dipilih sampai 12 bulan terakhir', function () {
    $inspector = User::factory()->create();
    $mitra = buatMitra(['contract_start' => now()->subYear()->toDateString()]);

    $empatBulanLalu = now()->startOfMonth()->subMonths(4)->format('Y-m');

    $this->actingAs($inspector)->post('/inspections', dataInspeksi($mitra, ['period' => $empatBulanLalu]))
        ->assertRedirect('/inspections');

    expect(Inspection::where('period', $empatBulanLalu)->exists())->toBeTrue();
});

// ---------- Pemberitahuan ramah untuk 403 ----------

test('akses ke halaman khusus admin menampilkan penjelasan, bukan halaman kosong', function () {
    $inspector = User::factory()->create();

    $this->actingAs($inspector)->get('/partners/create')
        ->assertForbidden()
        ->assertSee('Anda belum bisa membuka halaman ini')
        ->assertSee('khusus Admin')
        ->assertSee('Kembali');
});

test('inspector yang mengubah inspeksi orang lain mendapat penjelasan', function () {
    $pemilik = User::factory()->create();
    $lain = User::factory()->create();
    $inspection = inspeksiUntuk($pemilik);

    $this->actingAs($lain)->get("/inspections/{$inspection->id}/edit")
        ->assertForbidden()
        ->assertSee('dibuat oleh pengguna lain');
});

// ---------- Reset data ----------

test('data:reset menghapus semua data kecuali akun pengguna', function () {
    $admin = User::factory()->admin()->create();
    $mitra = buatMitra();
    $this->actingAs($admin)->post('/inspections', dataInspeksi($mitra))->assertRedirect();
    ChecklistTemplateItem::create([
        'section_code' => 'C', 'section_name' => 'X', 'code' => 'C16', 'criteria' => 'k', 'sort_order' => 16,
    ]);

    $hash = $admin->password;

    $this->artisan('data:reset', ['--force' => true])->assertSuccessful();

    expect(Partner::count())->toBe(0);
    expect(Inspection::count())->toBe(0);
    expect(ChecklistTemplateItem::count())->toBe(0);
    expect(SecurityEvent::count())->toBe(0);

    // Akun dan kata sandi tetap.
    expect(User::count())->toBe(1);
    expect(User::first()->password)->toBe($hash);
    expect(User::first()->role)->toBe('admin');
});

test('data:reset tanpa --force meminta konfirmasi dan bisa dibatalkan', function () {
    buatMitra();

    $this->artisan('data:reset')
        ->expectsConfirmation('Lanjutkan dan hapus semua data?', 'no')
        ->assertSuccessful();

    expect(Partner::count())->toBe(1);
});

// ---------- PT, brand, dan gerai ----------

test('satu PT bisa punya banyak brand dan gerai', function () {
    $admin = User::factory()->admin()->create();

    foreach ([['Kopi A', 'FB-09-01'], ['Roti B', 'FB-09-02']] as [$brand, $kode]) {
        $this->actingAs($admin)->post('/partners', [
            'partner_name' => 'PT Banyak Brand', 'brand' => $brand, 'room_code' => $kode,
            'category' => 'F&B', 'location' => 'L', 'terminal' => 'Domestic',
            'contract_start' => '2026-01-01', 'contract_end' => '2027-12-31',
        ])->assertRedirect();
    }

    expect(Company::count())->toBe(1);
    expect(Company::first()->partners()->count())->toBe(2);
});

test('halaman daftar mitra dikelompokkan per PT dan halaman PT menampilkan brand', function () {
    $inspector = User::factory()->create();
    buatMitra(['partner_name' => 'PT Kelompok', 'brand' => 'Brand Satu', 'room_code' => 'FB-01-01']);
    buatMitra(['partner_name' => 'PT Kelompok', 'brand' => 'Brand Dua', 'room_code' => 'FB-01-02']);

    $this->actingAs($inspector)->get('/partners')
        ->assertOk()->assertSee('PT Kelompok')->assertSee('2 brand')->assertSee('Brand Satu')->assertSee('Brand Dua');

    $company = Company::first();
    $this->actingAs($inspector)->get("/companies/{$company->id}")
        ->assertOk()->assertSee('Brand Satu')->assertSee('Inspeksi per Bulan');
});

test('hanya admin yang mengubah nama PT, dan semua gerai ikut berubah', function () {
    $inspector = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $mitra = buatMitra(['partner_name' => 'PT Lama']);

    $this->actingAs($inspector)->patch("/companies/{$mitra->company_id}", ['name' => 'PT Baru'])->assertForbidden();
    $this->actingAs($admin)->patch("/companies/{$mitra->company_id}", ['name' => 'PT Baru'])->assertRedirect();

    expect($mitra->fresh()->partner_name)->toBe('PT Baru');
});

// ---------- Hapus kriteria tambahan ----------

function inspeksiDenganTambahan(): array
{
    $admin = User::factory()->admin()->create();
    ChecklistTemplateItem::create([
        'section_code' => 'C', 'section_name' => 'X', 'code' => 'C16', 'criteria' => 'Kriteria tambahan', 'sort_order' => 16,
    ]);
    $mitra = buatMitra();
    test()->actingAs($admin)->post('/inspections', dataInspeksi($mitra))->assertRedirect();
    $inspection = Inspection::first();
    $item = $inspection->checklistItems()->where('code', 'C16')->first();

    return [$admin, $inspection, $item];
}

test('kriteria tambahan di inspeksi baru ditandai sebagai tambahan', function () {
    [, , $item] = inspeksiDenganTambahan();

    expect($item)->not->toBeNull();
    expect($item->is_addition)->toBeTrue();
});

test('admin menghapus kriteria tambahan dari inspeksi ini saja', function () {
    [$admin, $inspection, $item] = inspeksiDenganTambahan();

    $this->actingAs($admin)
        ->delete("/inspections/{$inspection->id}/checklist-items/{$item->id}", ['scope' => 'inspection'])
        ->assertRedirect();

    expect($inspection->checklistItems()->where('code', 'C16')->exists())->toBeFalse();
    expect(ChecklistTemplateItem::where('code', 'C16')->exists())->toBeTrue();
});

test('admin menghapus kriteria tambahan dari template: inspeksi baru tidak memuatnya, inspeksi lama utuh', function () {
    [$admin, $inspection, $item] = inspeksiDenganTambahan();
    $lain = buatMitra(['partner_name' => 'PT Lain', 'room_code' => 'RT-01-01', 'brand' => 'Lain']);
    $this->actingAs($admin)->post('/inspections', dataInspeksi($lain))->assertRedirect();
    $inspeksiLain = Inspection::where('partner_id', $lain->id)->first();

    $this->actingAs($admin)
        ->delete("/inspections/{$inspection->id}/checklist-items/{$item->id}", ['scope' => 'template'])
        ->assertRedirect();

    expect(ChecklistTemplateItem::where('code', 'C16')->exists())->toBeFalse();
    expect($inspeksiLain->checklistItems()->where('code', 'C16')->exists())->toBeTrue(); // riwayat utuh

    $baru = buatMitra(['partner_name' => 'PT Baru', 'room_code' => 'RT-02-02', 'brand' => 'Baru']);
    $this->actingAs($admin)->post('/inspections', dataInspeksi($baru))->assertRedirect();
    expect(Inspection::where('partner_id', $baru->id)->first()->checklistItems()->where('code', 'C16')->exists())->toBeFalse();
});

test('admin bisa menghapus kriteria standar dari inspeksi ini saja', function () {
    [$admin, $inspection] = inspeksiDenganTambahan();
    $standar = $inspection->checklistItems()->where('code', 'C1')->first();

    $this->actingAs($admin)
        ->delete("/inspections/{$inspection->id}/checklist-items/{$standar->id}", ['scope' => 'inspection'])
        ->assertRedirect();

    expect($inspection->checklistItems()->where('code', 'C1')->exists())->toBeFalse();
    expect(ChecklistTemplateRemoval::count())->toBe(0);

    $baru = buatMitra(['partner_name' => 'PT Baru', 'room_code' => 'RT-03-03', 'brand' => 'Baru']);
    $this->actingAs($admin)->post('/inspections', dataInspeksi($baru))->assertRedirect();
    expect(Inspection::where('partner_id', $baru->id)->first()->checklistItems()->where('code', 'C1')->exists())->toBeTrue();
});

test('admin bisa menghapus kriteria standar dari template, lalu memulihkannya', function () {
    [$admin, $inspection] = inspeksiDenganTambahan();
    $standar = $inspection->checklistItems()->where('code', 'C1')->first();

    $this->actingAs($admin)
        ->delete("/inspections/{$inspection->id}/checklist-items/{$standar->id}", ['scope' => 'template'])
        ->assertRedirect();

    expect(ChecklistTemplateRemoval::where('code', 'C1')->exists())->toBeTrue();

    $baru = buatMitra(['partner_name' => 'PT Baru', 'room_code' => 'RT-04-04', 'brand' => 'Baru']);
    $this->actingAs($admin)->post('/inspections', dataInspeksi($baru))->assertRedirect();
    expect(Inspection::where('partner_id', $baru->id)->first()->checklistItems()->where('code', 'C1')->exists())->toBeFalse();

    $this->actingAs($admin)->get('/checklist-proposals')->assertOk()->assertSee('Disembunyikan');

    $removal = ChecklistTemplateRemoval::first();
    $this->actingAs($admin)->post("/checklist-template-removals/{$removal->id}/restore")->assertRedirect();

    $lagi = buatMitra(['partner_name' => 'PT Lagi', 'room_code' => 'RT-05-05', 'brand' => 'Lagi']);
    $this->actingAs($admin)->post('/inspections', dataInspeksi($lagi))->assertRedirect();
    expect(Inspection::where('partner_id', $lagi->id)->first()->checklistItems()->where('code', 'C1')->exists())->toBeTrue();
});

test('admin bisa menghapus satu bagian (kategori) dari inspeksi dan dari template', function () {
    [$admin, $inspection] = inspeksiDenganTambahan();

    $this->actingAs($admin)
        ->delete("/inspections/{$inspection->id}/checklist-sections/C", ['scope' => 'inspection'])
        ->assertRedirect();
    expect($inspection->checklistItems()->where('section_code', 'C')->count())->toBe(0);
    expect(collect(ChecklistTemplate::sections())->contains('code', 'C'))->toBeTrue();

    $lain = buatMitra(['partner_name' => 'PT Lain', 'room_code' => 'RT-06-06', 'brand' => 'Lain']);
    $this->actingAs($admin)->post('/inspections', dataInspeksi($lain))->assertRedirect();
    $inspeksiLain = Inspection::where('partner_id', $lain->id)->first();

    $this->actingAs($admin)
        ->delete("/inspections/{$inspeksiLain->id}/checklist-sections/C", ['scope' => 'template'])
        ->assertRedirect();

    expect(collect(ChecklistTemplate::sections())->contains('code', 'C'))->toBeFalse();
    expect(ChecklistTemplateRemoval::whereNull('code')->where('section_code', 'C')->exists())->toBeTrue();
    expect(ChecklistTemplateItem::where('section_code', 'C')->count())->toBe(0);
});

test('inspector tidak bisa menghapus bagian', function () {
    [, $inspection] = inspeksiDenganTambahan();
    $inspector = User::factory()->create();

    $this->actingAs($inspector)
        ->delete("/inspections/{$inspection->id}/checklist-sections/C", ['scope' => 'inspection'])
        ->assertForbidden();

    expect($inspection->checklistItems()->where('section_code', 'C')->exists())->toBeTrue();
});

test('inspector tidak bisa menghapus kriteria tambahan', function () {
    [, $inspection, $item] = inspeksiDenganTambahan();
    $inspector = User::factory()->create();

    $this->actingAs($inspector)
        ->delete("/inspections/{$inspection->id}/checklist-items/{$item->id}", ['scope' => 'inspection'])
        ->assertForbidden();

    expect($item->fresh())->not->toBeNull();
});

test('admin menghapus kriteria tambahan dari halaman template', function () {
    $admin = User::factory()->admin()->create();
    $extra = ChecklistTemplateItem::create([
        'section_code' => 'C', 'section_name' => 'X', 'code' => 'C16', 'criteria' => 'k', 'sort_order' => 16,
    ]);

    $this->actingAs($admin)->get('/checklist-proposals')->assertOk()->assertSee('Kriteria Tambahan di Template');
    $this->actingAs($admin)->delete("/checklist-template-items/{$extra->id}")->assertRedirect();

    expect(ChecklistTemplateItem::count())->toBe(0);
});
