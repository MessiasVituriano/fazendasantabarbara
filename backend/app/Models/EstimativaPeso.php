<?php

namespace App\Models;

use App\Enums\OrigemPeso;
use App\Enums\StatusEstimativaPeso;
use App\Models\Concerns\PertenceAFazenda;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Peso estimado por foto lateral (origem FOTO_LATERAL). Não é pesagem: fica em tabela própria e não entra
 * no GMD, na engorda, no abate nem em relatórios, que leem só `pesagens` (balança).
 */
class EstimativaPeso extends Model
{
    use HasFactory, PertenceAFazenda;

    protected $table = 'estimativas_peso';

    protected $fillable = [
        'uuid', 'animal_id', 'usuario_id', 'origem', 'status', 'capturada_em',
        'caminho', 'caminho_miniatura', 'largura', 'altura', 'metadados_camera',
        'peso_estimado_kg', 'confianca', 'versao_modelo', 'avisos', 'motivo_falha', 'latencia_ms', 'processada_em',
    ];

    protected $attributes = [
        'origem' => 'FOTO_LATERAL',
        'status' => 'PENDENTE',
    ];

    protected function casts(): array
    {
        return [
            'origem' => OrigemPeso::class,
            'status' => StatusEstimativaPeso::class,
            'capturada_em' => 'datetime',
            'processada_em' => 'datetime',
            'metadados_camera' => 'array',
            'avisos' => 'array',
            'peso_estimado_kg' => 'decimal:2',
            'confianca' => 'decimal:3',
            'largura' => 'integer',
            'altura' => 'integer',
            'latencia_ms' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Remove os arquivos junto com o registro (mesmo disco das fotos dos animais).
        static::deleted(fn (self $estimativa) => FotoAnimal::disco()->delete([$estimativa->caminho, $estimativa->caminho_miniatura]));
    }

    public function animal(): BelongsTo
    {
        return $this->belongsTo(Animal::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function urlImagem(): string
    {
        return FotoAnimal::disco()->url($this->caminho);
    }

    public function urlMiniatura(): string
    {
        return FotoAnimal::disco()->url($this->caminho_miniatura);
    }

    /**
     * Peso inventado pelo modo fictício do serviço de visão (VISAO_MODO=ficticio), cuja versão começa com "TESTE".
     * Não tem relação com o peso real: a tela troca o selo de confiança por "Peso fictício · modo de teste".
     */
    public function ficticia(): bool
    {
        return str_starts_with(mb_strtoupper((string) $this->versao_modelo), 'TESTE');
    }

    /** ALTA, MEDIA ou BAIXA, pelos limites de config/pecuaria.php; null enquanto não há estimativa. */
    public function nivelConfianca(): ?string
    {
        if ($this->confianca === null) {
            return null;
        }
        $limites = config('pecuaria.estimativa_peso');

        return match (true) {
            (float) $this->confianca >= $limites['confianca_alta'] => 'ALTA',
            (float) $this->confianca >= $limites['confianca_media'] => 'MEDIA',
            default => 'BAIXA',
        };
    }
}
