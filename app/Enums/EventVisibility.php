<?php

namespace App\Enums;

enum EventVisibility: string
{
    case Private = 'private';
    case Public = 'public';
    case Searchable = 'searchable';

    /**
     * The tiers anyone signed in may find and open: public and searchable
     * while config('events.public_open_to_all') is on (the owner's decision
     * of 2026-12-03), searchable alone when it is off.
     *
     * @return list<self>
     */
    public static function openToAll(): array
    {
        return config('events.public_open_to_all') ? [self::Public, self::Searchable] : [self::Searchable];
    }

    /**
     * The same, as the values stored in events.visibility.
     *
     * @return list<string>
     */
    public static function openToAllValues(): array
    {
        return array_map(fn (self $visibility) => $visibility->value, self::openToAll());
    }

    public function isOpenToAll(): bool
    {
        return in_array($this, self::openToAll(), true);
    }
}
