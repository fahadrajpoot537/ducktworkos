<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AgreementVisit;
use App\Models\ServiceAgreement;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklist;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderFile;
use App\Services\Files\EquipmentFileStore;
use Dompdf\Dompdf;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AgreementVisitCompletionController extends Controller
{
    public function show(ServiceAgreement $agreement, AgreementVisit $visit): Response
    {
        $this->authorize('view', $agreement);
        $this->authorize('view', $visit);
        abort_unless((int) $visit->service_agreement_id === (int) $agreement->id, 404);

        return Inertia::render('App/Agreements/Completion', [
            'record' => $this->record($agreement, $visit, false),
        ]);
    }

    public function pdf(ServiceAgreement $agreement, AgreementVisit $visit, EquipmentFileStore $files): HttpResponse
    {
        $this->authorize('view', $agreement);
        $this->authorize('view', $visit);
        abort_unless((int) $visit->service_agreement_id === (int) $agreement->id, 404);
        $record = $this->record($agreement, $visit, true, $files);

        if ($record['summary'] === null) {
            throw ValidationException::withMessages(['visit' => 'This visit has no completion record yet.']);
        }

        $dompdf = new Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml(view('pdf.visit-completion', ['record' => $record])->render());
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$agreement->number.'-visit.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{agreement: string, due_date: string, unit: string, status_label: string, summary: string|null, checklist: list<array{label: string, result: string}>, photos: list<array{name: string, image: string|null}>, signature: array{name: string, image: string|null}|null, pdf_url: string}
     */
    private function record(ServiceAgreement $agreement, AgreementVisit $visit, bool $embed, ?EquipmentFileStore $files = null): array
    {
        $visit->load('equipment:id,manufacturer,model');
        $order = $visit->work_order_id === null ? null : WorkOrder::query()->find($visit->work_order_id);
        $checklist = [];
        $photos = [];
        $signature = null;

        if ($order instanceof WorkOrder && $order->completed_at !== null) {
            $listIds = WorkOrderChecklist::query()->where('work_order_id', $order->id)->pluck('id');
            $items = WorkOrderChecklistItem::query()->whereIn('work_order_checklist_id', $listIds)->orderBy('sort')->orderBy('id')->get();

            $stored = WorkOrderFile::query()->where('work_order_id', $order->id)->orderBy('id')->get();

            foreach ($items as $item) {
                $checklist[] = [
                    'label' => $item->label,
                    'result' => $this->result($item, $stored),
                ];
            }

            foreach ($stored as $file) {
                $kind = (string) $file->getAttribute('kind');
                $image = $embed && $files instanceof EquipmentFileStore ? $this->image($file, $files) : null;

                if ($kind === 'signature' && $signature === null) {
                    $signature = ['name' => $file->original_name, 'image' => $image];

                    continue;
                }

                $photos[] = ['name' => $file->original_name, 'image' => $image];
            }
        }

        return [
            'agreement' => $agreement->number,
            'due_date' => $visit->due_date->toDateString(),
            'unit' => trim((string) ($visit->equipment->manufacturer ?? '').' '.(string) ($visit->equipment->model ?? '')),
            'status_label' => match ($visit->status) {
                'completed' => 'Completed',
                'missed' => 'Missed',
                'skipped' => 'Skipped',
                'work_order_created' => 'Work order created',
                default => 'Scheduled',
            },
            'summary' => $order instanceof WorkOrder && is_string($order->completion_summary) && $order->completion_summary !== '' ? $order->completion_summary : null,
            'checklist' => $checklist,
            'photos' => $photos,
            'signature' => $signature,
            'pdf_url' => route('app.agreements.visits.completion.pdf', [$agreement, $visit]),
        ];
    }

    /**
     * @param  Collection<int, WorkOrderFile>  $files
     */
    private function result(WorkOrderChecklistItem $item, Collection $files): string
    {
        if (is_string($item->value_text) && $item->value_text !== '') {
            return $item->value_text;
        }

        if ($item->value_number !== null) {
            return (string) $item->value_number;
        }

        if ($item->value_check === true) {
            return 'Yes';
        }

        if ($item->value_check === false) {
            return 'No';
        }

        $type = (string) $item->getAttribute('item_type');

        if ($type === 'photo_required' && $files->contains(fn (WorkOrderFile $file): bool => (int) $file->getAttribute('checklist_item_id') === (int) $item->id && (string) $file->getAttribute('kind') === 'photo')) {
            return 'Done';
        }

        if ($type === 'signature_required' && is_string($item->signer_name) && trim($item->signer_name) !== '') {
            return 'Signed by '.$item->signer_name;
        }

        return $item->completed_at === null ? 'Not answered' : 'Done';
    }

    private function image(WorkOrderFile $file, EquipmentFileStore $files): ?string
    {
        $mime = $file->getAttribute('mime');
        $path = $file->getAttribute('stored_path');
        $size = $file->getAttribute('size_bytes');

        if (! is_string($mime) || ! str_starts_with($mime, 'image/') || ! is_string($path) || ! is_numeric($size) || (int) $size > 1500000) {
            return null;
        }

        if (! Storage::disk($files->diskName())->exists($path)) {
            return null;
        }

        $bytes = Storage::disk($files->diskName())->get($path);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }
}
