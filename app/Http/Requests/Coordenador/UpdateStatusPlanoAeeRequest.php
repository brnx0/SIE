<?php

namespace App\Http\Requests\Coordenador;

use App\Models\Diario\DiarioPlanoAee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

class UpdateStatusPlanoAeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Quem grava é decidido pela matriz de telas (middleware `tela`: Editar/Editar + excluir).
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'dae_status'          => ['required', 'in:aprovado,reprovado,correcao'],
            'dae_obs_coordenador' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $plano = $this->route('plano');
            if (! $plano instanceof DiarioPlanoAee) {
                return;
            }

            if ($plano->dae_status !== DiarioPlanoAee::STATUS_PENDENTE) {
                $v->errors()->add('dae_status', 'Apenas planos pendentes podem ser revisados.');
                return;
            }

            if ((int) $plano->dae_user_id === (int) $this->user()->id) {
                $v->errors()->add('dae_status', 'Você não pode validar um plano que você mesmo criou.');
                return;
            }
        });
    }

    public function attributes(): array
    {
        return [
            'dae_status'          => 'status',
            'dae_obs_coordenador' => 'observação do coordenador',
        ];
    }
}
