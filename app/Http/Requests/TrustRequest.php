<?php

namespace App\Http\Requests;

use App\Actions\ManageListingReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TrustRequest extends FormRequest
{
    public function rules(): array
    {
        $reason = ['required', 'string', 'max:1000', 'not_regex:/\x00/'];
        $pagination = ['page' => ['integer', 'between:1,10000'], 'per_page' => ['integer', 'between:1,50']];

        return match (true) {
            $this->routeIs('verification.submit.*') => [
                'documents' => ['required', 'array', 'list', 'max:'.config('trust.document_count')],
                'documents.*' => ['bail', 'required', 'file', 'max:'.config('trust.document_kib'), 'mimetypes:application/pdf,image/jpeg,image/png'],
            ],
            $this->routeIs('verification.review') => [
                'reason' => $this->route('decision') === 'approve' ? ['nullable', ...array_slice($reason, 1)] : [...$reason, 'min:3'],
            ],
            $this->routeIs('report.submit') => [
                'listing_id' => ['required', 'integer', 'between:1,999999999999999999'],
                'reason' => ['required', Rule::in(ManageListingReport::REASONS)],
                'description' => ['nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
            ],
            $this->routeIs('report.review') => [
                'status' => ['required', Rule::in(['under_review', 'resolved', 'dismissed'])],
                'reason' => $reason,
            ],
            $this->routeIs('verification.admin.index', 'verification.mine') => $pagination + [
                'status' => [Rule::in(['pending_review', 'verified', 'rejected', 'revoked'])],
            ],
            $this->routeIs('report.admin.index', 'report.mine') => $pagination + [
                'status' => [Rule::in(['open', 'under_review', 'resolved', 'dismissed'])],
            ],
            default => $pagination,
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_diff(array_keys($validator->getData()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'This field is not accepted.');
            }
            if ($this->routeIs('verification.submit.*') && $validator->errors()->isEmpty()) {
                foreach ($this->file('documents', []) as $index => $file) {
                    if (! $this->validDocument($file)) {
                        $validator->errors()->add("documents.$index", 'The document is malformed or unsupported.');
                    }
                }
            }
        }];
    }

    private function validDocument(UploadedFile $file): bool
    {
        $path = $file->getPathname();
        if ($file->getMimeType() === 'application/pdf') {
            $head = file_get_contents($path, false, null, 0, 16);
            $tail = file_get_contents($path, false, null, max(0, $file->getSize() - 2048));
            if (! is_string($head) || ! preg_match('/^%PDF-[12]\.[0-9]\r?\n/', $head)
                || ! is_string($tail) || ! preg_match('/startxref\s+(\d{1,8})\s+%%EOF\s*\z/D', $tail, $match)) {
                return false;
            }
            $offset = (int) $match[1];
            if ($offset < 9 || $offset >= $file->getSize()) {
                return false;
            }
            $xref = file_get_contents($path, false, null, $offset, min(1024, $file->getSize() - $offset));

            return is_string($xref) && (preg_match('/^xref\s+\d+\s+\d+\s/', $xref)
                || (preg_match('/^\d+\s+\d+\s+obj\b/', $xref) && preg_match('~/Type\s*/XRef\b~', $xref)));
        }

        $image = @getimagesize($path);
        if (! $image || $image[0] * $image[1] > 8000000 || ! function_exists('imagecreatefromstring')) {
            return false;
        }
        // Reject decoder warnings as well as a failed decode.
        $valid = true;
        set_error_handler(static function () use (&$valid): bool {
            $valid = false;

            return true;
        });
        try {
            $decoded = imagecreatefromstring(file_get_contents($path));

            return $valid && $decoded !== false;
        } finally {
            restore_error_handler();
        }
    }
}
