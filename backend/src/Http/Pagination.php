<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Paramètres de pagination communs : ?page=1&itemsPerPage=20 (max 100).
 */
final class Pagination
{
    public const MAX = 100;

    public function __construct(
        public readonly int $page,
        public readonly int $itemsPerPage,
    ) {
    }

    public static function depuis(Request $request, int $parDefaut = 20): self
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $ipp = (int) $request->query->get('itemsPerPage', $parDefaut);
        $ipp = min(self::MAX, max(1, $ipp));

        return new self($page, $ipp);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->itemsPerPage;
    }

    /** Découpe une liste déjà chargée en mémoire. */
    public function decouper(array $elements): array
    {
        return \array_slice(array_values($elements), $this->offset(), $this->itemsPerPage);
    }
}
