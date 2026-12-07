<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\EquipmentFileRequest;
use App\Models\Equipment;
use App\Models\EquipmentFile;
use App\Models\User;
use App\Services\Files\EquipmentFileStore;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EquipmentFileController extends Controller
{
    public function store(EquipmentFileRequest $request, Equipment $equipment, EquipmentFileStore $store, AuditLogger $audit): RedirectResponse
    {
        $upload = $request->file('file');
        abort_unless($upload !== null, 422);
        $actor = $request->user();
        $file = $store->store($equipment, $upload, $request->string('kind')->toString(), $actor instanceof User ? $actor : null);
        $audit->log('equipment.file_uploaded', 'Uploaded an equipment file.', $file);

        return back()->with('success', 'Saved.');
    }

    public function show(Request $request, Equipment $equipment, EquipmentFile $file, EquipmentFileStore $store): StreamedResponse
    {
        $this->authorize('viewFiles', $equipment);
        $this->owned($equipment, $file);

        return $store->stream($file, false, $request->boolean('download'));
    }

    public function thumbnail(Equipment $equipment, EquipmentFile $file, EquipmentFileStore $store): StreamedResponse
    {
        $this->authorize('viewFiles', $equipment);
        $this->owned($equipment, $file);

        return $store->stream($file, true);
    }

    public function destroy(Equipment $equipment, EquipmentFile $file, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('deleteFile', $equipment);
        $this->owned($equipment, $file);
        $file->delete();
        $audit->log('equipment.file_deleted', 'Deleted an equipment file.', $file);

        return back()->with('success', 'Saved.');
    }

    private function owned(Equipment $equipment, EquipmentFile $file): void
    {
        abort_unless((int) $file->equipment_id === (int) $equipment->id, 404);
    }
}
