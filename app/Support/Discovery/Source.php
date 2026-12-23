<?php

namespace App\Support\Discovery;

/** Where new songs of one mode come from. */
interface Source
{
    /**
     * Groups of songs that share a work, looked up only as they are asked for.
     *
     * @return iterable<int, array{lines: list<string>, work: array<string, mixed>, openings?: list<string|null>}>
     */
    public function batches(): iterable;
}
