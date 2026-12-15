<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\App\Concerns\RespondsForFieldSync;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\WorkOrderChecklistRequest;
use App\Http\Requests\App\WorkOrderFileRequest;
use App\Http\Requests\App\WorkOrderLaborRequest;
use App\Http\Requests\App\WorkOrderMaterialRequest;
use App\Http\Requests\App\WorkOrderSignatureRequest;
use App\Models\Company;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklist;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderFile;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Services\Files\EquipmentFileStore;
use App\Services\Operations\FieldEntryWriter;
use App\Services\Operations\WorkOrderFactory;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkOrderFieldController extends Controller
{
    use RespondsForFieldSync;

    public function answer(WorkOrderChecklistRequest $request, WorkOrder $workOrder, WorkOrderChecklistItem $item, FieldEntryWriter $writer): RedirectResponse|JsonResponse
    {
        $this->ownedItem($workOrder, $item);
        $number = $request->input('value_number');

        return $this->syncResult($request, $workOrder, fn () => $writer->answer(
            $item,
            $request->string('value_text')->toString() ?: null,
            is_numeric($number) ? (string) $number : null,
            $request->has('value_check') ? $request->boolean('value_check') : null,
            $request->string('client_uuid')->toString() ?: null,
            $this->user($request),
        ));
    }

    public function labor(WorkOrderLaborRequest $request, WorkOrder $workOrder, FieldEntryWriter $writer): RedirectResponse|JsonResponse
    {
        $technician = Technician::query()->where('ulid', $request->string('technician_ulid')->toString())->firstOrFail();
        $user = $this->user($request);

        if (! $user->can('work-order-entries.manage') && (int) $technician->user_id !== (int) $user->id) {
            throw ValidationException::withMessages(['technician_ulid' => 'Record time for yourself.']);
        }

        return $this->syncResult($request, $workOrder, fn () => $writer->labor(
            $workOrder,
            $technician->id,
            $request->integer('minutes'),
            $request->string('description')->toString() ?: null,
            $request->boolean('billable'),
            $request->string('client_uuid')->toString() ?: null,
            $this->laborAdjustment($workOrder, $request->string('adjustment_ulid')->toString()),
        ));
    }

    public function material(WorkOrderMaterialRequest $request, WorkOrder $workOrder, FieldEntryWriter $writer): RedirectResponse|JsonResponse
    {
        $price = $request->input('unit_price_cents');

        return $this->syncResult($request, $workOrder, fn () => $writer->material(
            $workOrder,
            $request->string('description')->toString(),
            $request->string('quantity')->toString(),
            $request->integer('unit_cost_cents'),
            is_numeric($price) ? (int) $price : null,
            $request->boolean('billable'),
            $request->boolean('taxable'),
            $request->string('sku')->toString() ?: null,
            $request->string('client_uuid')->toString() ?: null,
            $this->materialAdjustment($workOrder, $request->string('adjustment_ulid')->toString()),
        ));
    }

    public function storeFile(WorkOrderFileRequest $request, WorkOrder $workOrder, EquipmentFileStore $store, SettingsResolver $settings, AuditLogger $audit): RedirectResponse|JsonResponse
    {
        $upload = $request->file('file');
        abort_unless($upload instanceof UploadedFile, 422);
        $item = $this->optionalItem($workOrder, $request->string('checklist_item_ulid')->toString());
        $company = $this->company($workOrder);

        return $this->syncResult($request, $workOrder, fn () => $this->keepFile(
            $workOrder,
            $upload,
            $request->string('kind')->toString(),
            $request->string('client_uuid')->toString() ?: null,
            null,
            $item,
            $store,
            $settings->integer($company, 'equipment.files.max_bytes'),
            false,
            $this->user($request),
            $audit,
        ));
    }

    public function signature(WorkOrderSignatureRequest $request, WorkOrder $workOrder, EquipmentFileStore $store, SettingsResolver $settings, AuditLogger $audit): RedirectResponse|JsonResponse
    {
        $upload = $request->file('file');
        abort_unless($upload instanceof UploadedFile, 422);
        $item = $this->optionalItem($workOrder, $request->string('checklist_item_ulid')->toString());
        $company = $this->company($workOrder);
        $name = trim($request->string('signer_name')->toString());

        return $this->syncResult($request, $workOrder, function () use ($workOrder, $upload, $request, $name, $item, $store, $settings, $company, $audit): WorkOrderFile {
            $file = $this->keepFile(
                $workOrder,
                $upload,
                'signature',
                $request->string('client_uuid')->toString() ?: null,
                $name,
                $item,
                $store,
                $settings->integer($company, 'work_orders.signature_max_bytes'),
                true,
                $this->user($request),
                $audit,
            );

            if ($item instanceof WorkOrderChecklistItem) {
                $item->signer_name = $name;
                $item->setAttribute('signed_at', now());
                $item->setAttribute('completed_at', now());
                $item->save();
            }

            return $file;
        });
    }

    public function showFile(WorkOrder $workOrder, WorkOrderFile $file, EquipmentFileStore $store): StreamedResponse
    {
        $this->authorize('view', $workOrder);
        $this->ownedFile($workOrder, $file);
        $path = $file->getAttribute('stored_path');
        $mime = $file->getAttribute('mime');
        abort_unless(is_string($path) && $path !== '' && is_string($mime) && $mime !== '', 404);

        return Storage::disk($store->diskName())->response($path, $file->original_name, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ], 'inline');
    }

    public function scheduleReturn(Request $request, WorkOrder $workOrder, WorkOrderFactory $factory): RedirectResponse
    {
        $this->authorize('scheduleReturn', $workOrder);

        if ($workOrder->status !== WorkOrderStatus::Completed) {
            throw ValidationException::withMessages(['status' => 'Complete the job before scheduling a return visit. Nothing was saved.']);
        }

        $return = $factory->scheduleReturn($workOrder, $this->user($request));

        return to_route('app.work-orders.show', $return)->with('success', 'Saved.');
    }

    public function close(WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('close', $workOrder);

        if ($workOrder->status !== WorkOrderStatus::Completed) {
            throw ValidationException::withMessages(['status' => 'Finish the job before closing it. Nothing was saved.']);
        }

        return back()->with('success', 'This job stays closed.');
    }

    private function keepFile(
        WorkOrder $order,
        UploadedFile $upload,
        string $kind,
        ?string $clientUuid,
        ?string $signer,
        ?WorkOrderChecklistItem $item,
        EquipmentFileStore $store,
        int $maxBytes,
        bool $pngOnly,
        User $actor,
        AuditLogger $audit,
    ): WorkOrderFile {
        if (is_string($clientUuid) && $clientUuid !== '') {
            $existing = WorkOrderFile::query()->where('client_uuid', $clientUuid)->first();

            if ($existing instanceof WorkOrderFile) {
                $this->ownedFile($order, $existing);

                return $existing;
            }
        }

        $company = $this->company($order);
        $kept = $store->keep($upload, 'companies/'.$company->ulid.'/work-orders/'.$order->ulid, $pngOnly, $maxBytes);
        $file = new WorkOrderFile([
            'kind' => $kind,
            'original_name' => $kept['original'],
            'signer_name' => $signer,
            'client_uuid' => $clientUuid,
        ]);
        $file->setAttribute('work_order_id', $order->id);
        $file->setAttribute('checklist_item_id', $item?->id);
        $file->setAttribute('stored_path', $kept['path']);
        $file->setAttribute('mime', $kept['mime']);
        $file->setAttribute('size_bytes', $kept['size']);
        $file->setAttribute('sha256', $kept['sha256']);
        $file->setAttribute('uploaded_by', (int) $actor->company_id === (int) $order->company_id ? $actor->id : null);

        if ($signer !== null) {
            $file->setAttribute('signed_at', now());
        }

        $file->save();
        $audit->log('work_orders.file_uploaded', 'Uploaded a job file.', $file);

        return $file;
    }

    private function laborAdjustment(WorkOrder $order, string $ulid): ?int
    {
        if ($ulid === '') {
            return null;
        }

        $prior = WorkOrderLaborEntry::query()->where('ulid', $ulid)->first();
        abort_unless($prior instanceof WorkOrderLaborEntry && (int) $prior->getAttribute('work_order_id') === (int) $order->id, 404);

        return $prior->id;
    }

    private function materialAdjustment(WorkOrder $order, string $ulid): ?int
    {
        if ($ulid === '') {
            return null;
        }

        $prior = WorkOrderMaterialEntry::query()->where('ulid', $ulid)->first();
        abort_unless($prior instanceof WorkOrderMaterialEntry && (int) $prior->getAttribute('work_order_id') === (int) $order->id, 404);

        return $prior->id;
    }

    private function optionalItem(WorkOrder $order, string $ulid): ?WorkOrderChecklistItem
    {
        if ($ulid === '') {
            return null;
        }

        $item = WorkOrderChecklistItem::query()->where('ulid', $ulid)->first();
        abort_unless($item instanceof WorkOrderChecklistItem, 404);
        $this->ownedItem($order, $item);

        return $item;
    }

    private function ownedItem(WorkOrder $order, WorkOrderChecklistItem $item): void
    {
        $listId = $item->getAttribute('work_order_checklist_id');
        $list = is_numeric($listId) ? WorkOrderChecklist::query()->find((int) $listId) : null;
        abort_unless($list instanceof WorkOrderChecklist && (int) $list->getAttribute('work_order_id') === (int) $order->id, 404);
    }

    private function ownedFile(WorkOrder $order, WorkOrderFile $file): void
    {
        abort_unless((int) $file->getAttribute('work_order_id') === (int) $order->id, 404);
    }

    private function company(WorkOrder $order): Company
    {
        $company = Company::query()->find($order->company_id);

        if (! $company instanceof Company) {
            throw ValidationException::withMessages(['work_order' => 'This job could not be saved.']);
        }

        return $company;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
