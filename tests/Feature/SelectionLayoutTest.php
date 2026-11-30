<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;

beforeEach(function () {
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actingAs(User::factory()->administrator()->create());
});

test('every selectable listing renders compact accessible controls and stable delete actions', function (string $kind, string $model) {
    $record = $model::factory()->create();
    $page = $this->get(route($kind.'.index'))->assertOk();
    $page->assertSee('0 selected')->assertSee('Clear selection')->assertSee('data-selection-actions hidden', false);
    $page->assertSee('data-selection-cell', false)->assertDontSee('data-label="Select"', false);
    $page->assertSee('aria-label="Delete '.e($record->name ?? $record->asset_tag).'"', false);
    $page->assertDontSee('@endcan')->assertDontSee('@endif');
    expect(substr_count($page->getContent(), 'sidebar-group-separator'))->toBe(6);
})->with([['categories', ItemCategory::class], ['items', Item::class], ['locations', Location::class], ['equipment', Equipment::class]]);
