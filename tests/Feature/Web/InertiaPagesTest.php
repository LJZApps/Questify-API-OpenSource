<?php

use Inertia\Testing\AssertableInertia as Assert;

test('home page renders inertia component', function () {
    $response = $this->get(route('home'));

    $response->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('privacyUrl', route('legal.privacy'))
            ->where('imprintUrl', route('legal.imprint'))
            ->where('downloadUrl', 'https://play.google.com/store/apps/details?id=de.ljz.questify')
            ->where('supportEmail', config('mail.support.address'))
        );
});

test('changelog page renders inertia component', function () {
    $response = $this->get(route('changelog'));

    $response->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Changelog')
            ->where('changelogUrl', route('changelog'))
        );
});

test('privacy page renders inertia component', function () {
    $response = $this->get(route('legal.privacy'));

    $response->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Legal/Privacy')
            ->where('homeUrl', route('home'))
            ->where('imprintUrl', route('legal.imprint'))
            ->where('supportEmail', config('mail.support.address'))
        );
});

test('imprint page renders inertia component', function () {
    $response = $this->get(route('legal.imprint'));

    $response->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Legal/Imprint')
            ->where('homeUrl', route('home'))
            ->where('privacyUrl', route('legal.privacy'))
            ->where('supportEmail', config('mail.support.address'))
        );
});
