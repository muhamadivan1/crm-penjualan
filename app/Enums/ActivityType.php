<?php

namespace App\Enums;

/** Jenis aktivitas follow-up yang dicatat sales. */
enum ActivityType: string
{
    case Call = 'call';
    case Meeting = 'meeting';
    case Email = 'email';
    case Task = 'task';

    public function label(): string
    {
        return match ($this) {
            self::Call => 'Telepon',
            self::Meeting => 'Pertemuan',
            self::Email => 'Email',
            self::Task => 'Tugas',
        };
    }
}
