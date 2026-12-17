<?php

namespace Hamin\FormBuilder\Http\Controllers;

use Hamin\FormBuilder\Models\Form;
use Hamin\FormBuilder\Models\FormSubmission;
use Hamin\FormBuilder\Support\XlsxWriter;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

// دانلود فایل‌های پاسخ‌ها و خروجی CSV (فقط از پنل مدیریت؛ middleware و gate در ServiceProvider)
class FileController extends Controller
{
    public function download(FormSubmission $submission, string $field, int $index)
    {
        $file = $submission->data[$field][$index] ?? null;
        abort_unless(is_array($file) && isset($file['path']), 404);

        $disk = Storage::disk(config('form-builder.storage.disk'));
        abort_unless($disk->exists($file['path']), 404);

        return $disk->download($file['path'], $file['name'] ?? basename($file['path']));
    }

    public function export(Form $form)
    {
        $form->load('fields');

        $format = config('form-builder.export.format', 'xlsx');
        if ($format === 'xlsx' && ! class_exists(\ZipArchive::class)) {
            $format = 'csv'; // افزونه zip پی‌اچ‌پی روی هاست نیست
        }

        $base = 'form-'.$form->id.'-'.now()->format('Y-m-d');

        if ($format === 'xlsx') {
            $xlsx = new XlsxWriter;
            foreach ($this->exportRows($form) as $row) {
                $xlsx->addRow($row);
            }

            return response()->download($xlsx->save(), $base.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        // CSV (UTF-8 با BOM). جداکننده ستون‌ها در config: export.delimiter
        return response()->streamDownload(function () use ($form) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $delimiter = (string) config('form-builder.export.delimiter', ',');

            foreach ($this->exportRows($form) as $row) {
                fputcsv($out, $row, $delimiter);
            }

            fclose($out);
        }, $base.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ردیف عنوان و سپس ردیف هر پاسخ. هر فیلد یک ستون؛ فقط استان و شهر دو ستون جدا می‌گیرد
    private function exportRows(Form $form): \Generator
    {
        $names = $form->fields->pluck('name')->all();
        $locationNames = $form->fields->filter->isLocation()->pluck('name')->all();

        // فیلدهایی که حذف شده‌اند ولی در پاسخ‌های قدیمی هستند
        $extra = [];
        $form->submissions()->select('labels')->lazyById(200)->each(function ($s) use (&$extra, $names) {
            foreach ((array) $s->labels as $name => $label) {
                if (! in_array($name, $names, true)) {
                    $extra[$name] = $label;
                }
            }
        });

        $headers = [];
        foreach ($form->fields as $field) {
            array_push($headers, ...($field->isLocation() ? ['استان', 'شهر'] : [$field->label]));
        }

        yield ['شناسه', 'تاریخ ثبت', 'کاربر', ...$headers, ...array_values($extra)];

        foreach ($form->submissions()->with('user')->lazyById(200) as $s) {
            $row = [
                $s->id,
                function_exists('jdate') ? jdate($s->created_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') : $s->created_at->format('Y-m-d H:i'),
                $s->user ? trim(($s->user->first_name ?? '').' '.($s->user->last_name ?? '')) ?: ($s->user->name ?? $s->user_id) : 'مهمان',
            ];

            foreach ([...$names, ...array_keys($extra)] as $name) {
                if (in_array($name, $locationNames, true)) {
                    $value = $s->data[$name] ?? null;
                    // پاسخ‌های جدید: ['state' => ..., 'city' => ...]؛ پاسخ‌های قدیمی (متن شهر): همه در ستون شهر
                    $row[] = is_array($value) ? ($value['state'] ?? '') : '';
                    $row[] = is_array($value) ? ($value['city'] ?? '') : $s->displayValue($name);
                    continue;
                }

                $row[] = $s->displayValue($name);
            }

            yield $row;
        }
    }
}
