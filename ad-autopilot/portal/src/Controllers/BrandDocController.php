<?php
declare(strict_types=1);

namespace Portal\Controllers;

use Portal\Models\BrandDocModel;
use Portal\Config\Env;
use DomainException;
use Throwable;

final class BrandDocController extends Controller
{
    public function guide(): void
    {
        if ($this->clientId !== 1 || !is_readable(Env::guide())) {
            throw new DomainException('Guide unavailable.');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="trailmark_us_guidelines.pdf"');
        readfile(Env::guide());
    }

    public function show(): void
    {
        $this->render('brand', 'Brand library', [
            'guide' => $this->clientId === 1 && is_readable(Env::guide()),
            'documents' => (new BrandDocModel($this->db, $this->clientId))->recent(),
        ]);
    }

    public function upload(): void
    {
        $region = $this->region();
        [$temp, $name] = $this->uploadFile('pdf');
        if (file_get_contents($temp, false, null, 0, 5) !== '%PDF-') {
            throw new DomainException('Choose a PDF with selectable text.');
        }
        $directory = dirname(__DIR__, 2) . '/storage/' . $this->clientId . '/' . $region;
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new DomainException('Private storage is unavailable.');
        }
        $path = $directory . '/' . bin2hex(random_bytes(20)) . '.pdf';
        if (!move_uploaded_file($temp, $path)) {
            throw new DomainException('Could not store the PDF.');
        }
        try {
            $count = $this->worker->index($region, $path, $name);
            (new BrandDocModel($this->db, $this->clientId))->save($region, $name, $path, $count);
        } catch (Throwable $error) {
            unlink($path);
            throw $error;
        }
        $this->success('/upload-brand-doc', "Indexed $count text chunks for $region.");
    }
}
