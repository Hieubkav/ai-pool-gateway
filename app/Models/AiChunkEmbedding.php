<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiChunkEmbedding extends Model
{
    protected $table = 'ai_chunk_embeddings';

    protected $fillable = [
        'chunk_hash',
        'model',
        'dimensions',
        'vector_b64',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'dimensions' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * L2-normalize and pack a float vector into compact base64 float32 (4 bytes/dim -> ~5.4 KB for 1024 dims).
     *
     * @param  list<float|int>  $floats
     */
    public static function encodeNormalizedVector(array $floats): string
    {
        $unit = self::l2Normalize($floats);
        if ($unit === []) {
            return '';
        }

        return base64_encode(pack('g*', ...$unit));
    }

    /**
     * Decode base64 float32 back into a unit-normalized float array.
     *
     * @return list<float>
     */
    public static function decodeVector(string $encoded): array
    {
        $bin = base64_decode($encoded, true);
        if (! is_string($bin) || $bin === '' || (strlen($bin) % 4) !== 0) {
            return [];
        }

        $unpacked = unpack('g*', $bin);
        if (! is_array($unpacked) || $unpacked === []) {
            return [];
        }

        return array_values(array_map('floatval', $unpacked));
    }

    /**
     * @param  list<float|int>  $floats
     * @return list<float>
     */
    public static function l2Normalize(array $floats): array
    {
        $sumSq = 0.0;
        foreach ($floats as $v) {
            $f = (float) $v;
            $sumSq += $f * $f;
        }

        if ($sumSq <= 0.0) {
            return [];
        }

        $norm = sqrt($sumSq);
        $unit = [];
        foreach ($floats as $v) {
            $unit[] = (float) $v / $norm;
        }

        return $unit;
    }
}
