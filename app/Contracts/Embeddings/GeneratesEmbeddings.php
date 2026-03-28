<?php

namespace App\Contracts\Embeddings;

interface GeneratesEmbeddings
{
    /**
     * @return array<int, float>
     */
    public function generate(string $input): array;
}
