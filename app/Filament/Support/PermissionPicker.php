<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Support\PermissionRegistry;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Components\Tabs;
use Illuminate\Support\Collection;

/**
 * Grouped permission checkboxes, tabbed by section (People / Academics / Fees ...).
 * Form state lives under `perms.<group>` as arrays of permission names.
 *
 * Escalation guard: a non-super-admin can only tick permissions they hold themselves.
 */
class PermissionPicker
{
    public static function make(string $statePath = 'perms'): Tabs
    {
        $actor = auth()->user();
        $tabs = [];

        foreach (PermissionRegistry::sections() as $section => $groups) {
            $fieldsets = [];
            foreach ($groups as $group => $def) {
                $fieldsets[] = Fieldset::make($def['label'])->schema([
                    CheckboxList::make("{$statePath}.{$group}")
                        ->hiddenLabel()
                        ->options(collect($def['abilities'])->mapWithKeys(fn ($label, $ability) => ["{$group}.{$ability}" => $label])->all())
                        ->disableOptionWhen(fn (string $value) => ! ($actor?->hasPermission($value)))
                        ->bulkToggleable()
                        ->columns(2),
                ])->columns(1);
            }

            $tabs[] = Tabs\Tab::make($section)->schema($fieldsets)->columns(2);
        }

        return Tabs::make('Permissions')->tabs($tabs)->columnSpanFull();
    }

    /** Turn a flat list of permission names into the `perms.<group>` state shape. */
    public static function toState(iterable $names): array
    {
        $state = [];
        foreach ($names as $name) {
            $group = explode('.', $name, 2)[0];
            $state[$group][] = $name;
        }

        return $state;
    }

    /** Flatten submitted state back to valid permission names (unknown names are dropped). */
    public static function toNames(?array $state): array
    {
        $valid = PermissionRegistry::names();
        $names = collect($state ?? [])->flatten()->filter(fn ($n) => in_array($n, $valid, true))->unique()->values();

        return $names->all();
    }

    /**
     * Server-side escalation guard. Returns the final list a target should hold:
     * non-super-admin actors may only add/remove permissions they themselves hold.
     */
    public static function constrain(User $actor, array $requested, Collection|array $current): array
    {
        if ($actor->isSuperAdmin()) {
            return $requested;
        }

        $mine = $actor->permissionNames();
        $current = collect($current);

        $allowedRequested = collect($requested)->filter(fn ($n) => $mine->contains($n));
        $untouchable = $current->reject(fn ($n) => $mine->contains($n));

        return $allowedRequested->merge($untouchable)->unique()->values()->all();
    }
}
