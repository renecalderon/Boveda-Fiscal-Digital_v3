<?php

namespace App\Http\Controllers;

use App\Models\ReportExport;
use Illuminate\Support\Facades\Storage;

class ReportesController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:reporte-emitidas|reporte-recibidas|determinacion-impuestos');
    }

    /** Lista los reportes en background del usuario autenticado. */
    public function index()
    {
        $reportes = ReportExport::where('user_id', auth()->id())
            ->latest()
            ->limit(100)
            ->get();

        return view('reportes.index', compact('reportes'));
    }

    /** Descarga el Excel ya generado (sólo el dueño). */
    public function download($id)
    {
        $report = ReportExport::where('user_id', auth()->id())->findOrFail($id);

        if (!$report->isCompleted() || !$report->file_path || !Storage::disk('local')->exists($report->file_path)) {
            abort(404, 'El reporte no está disponible.');
        }

        return Storage::disk('local')->download($report->file_path, $report->file_name);
    }

    /** Elimina el registro y su archivo (sólo el dueño). */
    public function destroy($id)
    {
        $report = ReportExport::where('user_id', auth()->id())->findOrFail($id);

        if ($report->file_path && Storage::disk('local')->exists($report->file_path)) {
            Storage::disk('local')->delete($report->file_path);
        }

        $report->delete();

        return back()->with('success', 'Reporte eliminado.');
    }
}
