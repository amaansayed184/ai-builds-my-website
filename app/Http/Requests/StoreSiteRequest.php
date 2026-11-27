<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSiteRequest extends FormRequest
{
    /**
     * Accepted upload types, checked against the file's real MIME type.
     * knowledge.md rule 6: never trust the extension alone.
     */
    public const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'text/plain',
        'text/csv',
        'application/csv',
        'application/vnd.ms-excel',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'website' => ['nullable', 'url:http,https', 'max:2048'],
            'links' => ['nullable', 'array', 'max:10'],
            'links.*' => ['url:http,https', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'We need the business name to get started.',
            'city.required' => 'We need the city so we can tell businesses with the same name apart.',
            'links.max' => 'Add up to 10 links at a time.',
            'files.max' => 'Upload up to 5 files at a time.',
            'files.*.max' => 'Each file must be 10 MB or smaller.',
        ];
    }

    /**
     * The links field comes from a textarea, one URL per line.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('links')) {
            return;
        }

        $links = $this->input('links');

        if (is_string($links)) {
            $links = preg_split('/\R/', $links) ?: [];
        }

        $this->merge([
            'links' => array_values(array_filter(array_map('trim', (array) $links))),
        ]);
    }

    /**
     * Reject files whose real content type is not on the allow list.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ($this->file('files') ?? [] as $index => $file) {
                $mime = $file->getMimeType();

                if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
                    $validator->errors()->add(
                        "files.{$index}",
                        __(':name is not a file type we can read. Upload a PDF, text or CSV file, a Word document, or an image.', [
                            'name' => $file->getClientOriginalName(),
                        ]),
                    );
                }
            }
        });
    }
}
