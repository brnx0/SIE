<?php

namespace App\Http\Requests\Secretaria;

use Illuminate\Foundation\Http\FormRequest;

class StoreAcessoProfessorRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Quem grava é decidido pela matriz de telas (middleware `tela`: Editar/Editar + excluir).
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'fun_ids'   => ['required', 'array', 'min:1'],
            'fun_ids.*' => ['integer', 'exists:edu_funcionario,fun_id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'fun_ids' => 'professores',
        ];
    }
}
