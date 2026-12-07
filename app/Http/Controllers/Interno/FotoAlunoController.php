<?php

namespace App\Http\Controllers\Interno;

use App\Http\Controllers\Controller;
use App\Models\Aluno\Aluno;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** Foto do aluno para o FacialHub (token de serviço). */
class FotoAlunoController extends Controller
{
    public function show(int $alnId): Response|\Illuminate\Http\JsonResponse
    {
        $foto = $this->ler($alnId);
        if (! $foto) {
            return response()->json(['message' => 'Foto não encontrada.'], 404);
        }

        return response($foto['bytes'], 200, [
            'Content-Type'  => $foto['mime'],
            'X-Foto-Origem' => $foto['origem'],
        ]);
    }

    public function lote(Request $request)
    {
        $dados = $request->validate([
            'ids'   => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $fotos = [];
        foreach (array_unique($dados['ids']) as $id) {
            $foto = $this->ler((int) $id);
            if ($foto) {
                $fotos[] = ['aln_id' => (int) $id, 'origem' => $foto['origem'], 'base64' => base64_encode($foto['bytes'])];
            }
        }

        return response()->json(['fotos' => $fotos]);
    }

    /** @return array{bytes:string,mime:string,origem:string}|null */
    private function ler(int $alnId): ?array
    {
        $origem = Aluno::query()->where('aln_id', $alnId)->value('aln_foto');
        if (! $origem) {
            return null;
        }

        $disco = Storage::disk('public');
        if (! $disco->exists($origem)) {
            return null;
        }

        $bytes = $disco->get($origem);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/jpeg';
        if (! str_starts_with($mime, 'image/')) {
            $mime = 'image/jpeg';
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'origem' => $origem];
    }
}
