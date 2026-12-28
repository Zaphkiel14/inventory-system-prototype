<?php

beforeEach(function () {
    fakeAreaHierarchy();
});

test('the requester portal renders each guest tour anchor', function (string $anchor) {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-tour="portal.'.$anchor.'"', false);
})->with([
    'tabs' => 'tabs',
    'tracking tab' => 'tab-track',
    'requester details' => 'requester',
    'requesting area picker' => 'designation',
    'item lines' => 'items',
    'add item button' => 'add-item',
    'submit button' => 'submit',
    'tracking field' => 'tracking',
    'replay link' => 'tour-link',
]);

test('guests can replay the portal tour, which remembers itself per browser', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Take the tour')
        ->assertSee('portal-tour-done');
});
