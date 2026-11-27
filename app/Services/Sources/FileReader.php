<?php

namespace App\Services\Sources;

use App\Models\Source;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Turns an uploaded file into plain text.
 *
 * Text and CSV are read directly, PDFs with a pure-PHP parser, DOCX from its
 * XML, and images through the vision reader. Anything we cannot read fails
 * with a plain reason instead of an exception the owner cannot act on.
 */
class FileReader
{
    private const MAX_TEXT_CHARS = 20000;

    private const TEXT_MIMES = [
        'text/plain',
        'text/csv',
        'application/csv',
        'application/vnd.ms-excel',
    ];

    private const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const DOC_MIME = 'application/msword';

    public function __construct(private readonly ImageReader $images) {}

    public function read(Source $source): ReadResult
    {
        if (! is_string($source->path) || $source->path === '') {
            return ReadResult::failed('This source has no file attached.');
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($source->path)) {
            return ReadResult::failed('We could not find the uploaded file. Upload it again.');
        }

        $mime = $source->mime_type ?? '';

        return match (true) {
            in_array($mime, self::TEXT_MIMES, true) => $this->fromText((string) $disk->get($source->path)),
            $mime === 'application/pdf' => $this->fromPdf($disk->path($source->path)),
            $mime === self::DOCX_MIME => $this->fromDocx($disk->path($source->path)),
            $mime === self::DOC_MIME => ReadResult::failed('Old Word (.doc) files cannot be read. Save the document as PDF or DOCX and upload it again.'),
            str_starts_with($mime, 'image/') => $this->images->read($source),
            default => ReadResult::failed('We do not know how to read this file type.'),
        };
    }

    private function fromText(string $text): ReadResult
    {
        $text = trim($text);

        if ($text === '') {
            return ReadResult::failed('That file had no text in it.');
        }

        return ReadResult::read(mb_substr($text, 0, self::MAX_TEXT_CHARS));
    }

    private function fromPdf(string $path): ReadResult
    {
        try {
            $pdf = (new Parser)->parseFile($path);
            $text = trim($pdf->getText());
        } catch (Throwable $e) {
            Log::warning('PDF could not be parsed', ['error' => $e->getMessage()]);

            return ReadResult::failed('We could not read this PDF. It may be damaged or password-protected. Upload it again, or send a photo of it.');
        }

        if ($text === '') {
            return ReadResult::failed('This PDF has no selectable text — it is probably a scan. Upload a photo of it instead and we will read the image.');
        }

        return ReadResult::read(mb_substr($text, 0, self::MAX_TEXT_CHARS));
    }

    private function fromDocx(string $path): ReadResult
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return ReadResult::failed('We could not open this Word document. Save it as PDF and upload it again.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xml) || $xml === '') {
            return ReadResult::failed('We could not find any text in this Word document.');
        }

        $xml = str_replace(['</w:p>', '<w:br/>', '<w:tab/>'], ["\n", "\n", ' '], $xml);
        $text = trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($text === '') {
            return ReadResult::failed('That Word document had no text in it.');
        }

        return ReadResult::read(mb_substr($text, 0, self::MAX_TEXT_CHARS));
    }
}
