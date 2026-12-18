<?php

namespace App\Http\Controllers;

use App\Models\AcuseCancelacion;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AcuseCancelacionCfdiController extends Controller
{
    public function show(AcuseCancelacion $acuse): Response
    {
        $this->authorize('download', $acuse);

        $contenido = Storage::disk($acuse->disk)->get($acuse->path);
        if (!is_string($contenido)) {
            abort(404);
        }

        $sha256 = (string) $acuse->sha256;
        if ($sha256 === '' || !hash_equals($sha256, hash('sha256', $contenido))) {
            abort(409, 'El acuse no superó la validación de integridad.');
        }

        $extension = $acuse->mime === 'application/pdf' ? 'pdf' : 'xml';
        $nombre = sprintf('%s-%s-%s.%s', $acuse->uuid, $acuse->tipo, substr($acuse->sha256, 0, 12), $extension);

        return response($contenido)
            ->header('Content-Type', $acuse->mime ?: 'application/xml')
            ->header('Content-Disposition', 'inline; filename="' . $nombre . '"')
            ->header('Cache-Control', 'private, max-age=3600')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
