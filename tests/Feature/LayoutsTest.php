<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    Route::get('/test-public-layout', function () {
        return view('layouts.public', ['title' => 'Test Public']);
    });

    Route::get('/test-app-layout', function () {
        return view('layouts.app', ['title' => 'Test App', 'header' => 'My Dashboard']);
    });

    Route::get('/test-station-layout', function () {
        return view('layouts.station', ['title' => 'Test Station', 'stationTitle' => 'Attendance Kiosk']);
    });

    Route::get('/test-guest-layout', function () {
        return view('layouts.guest', ['title' => 'Test Guest', 'heading' => 'Login to Portal']);
    });
});

test('public layout renders brand, navigation and livewire assets', function () {
    $response = $this->get('/test-public-layout');

    $response->assertStatus(200);
    $response->assertSee('EduPortal');
    $response->assertSee('Institute & Nursery', false);
    $response->assertSee('livewire');
});

test('app layout renders navigation and header', function () {
    $response = $this->get('/test-app-layout');

    $response->assertStatus(200);
    $response->assertSee('My Dashboard');
    $response->assertSee('Classes &amp; Groups', false);
});

test('station layout renders station title and kiosk controls', function () {
    $response = $this->get('/test-station-layout');

    $response->assertStatus(200);
    $response->assertSee('Attendance Kiosk');
    $response->assertSee('ONLINE');
});

test('guest layout renders authentication card', function () {
    $response = $this->get('/test-guest-layout');

    $response->assertStatus(200);
    $response->assertSee('Login to Portal');
});

test('home and about pages render distinct content and highlight active navigation links', function () {
    $homeResponse = $this->get(route('home'));
    $homeResponse->assertOk();
    $homeResponse->assertSee('Unified Education & Nursery Excellence');
    $homeResponse->assertDontSee('Our Mission & Campus Model');
    $homeResponse->assertSeeInOrder(['href="'.route('home').'"', 'aria-current="page"'], false);
    expect(substr_count($homeResponse->getContent(), 'aria-current="page"'))->toBe(2);

    $aboutResponse = $this->get(route('public.about'));
    $aboutResponse->assertOk();
    $aboutResponse->assertSee('Our Mission & Campus Model');
    $aboutResponse->assertDontSee('Unified Education & Nursery Excellence');
    $aboutResponse->assertSeeInOrder(['href="'.route('public.about').'"', 'aria-current="page"'], false);
    expect(substr_count($aboutResponse->getContent(), 'aria-current="page"'))->toBe(2);
});

test('public pages mark only the current navigation item as active', function (string $routeName) {
    $response = $this->get(route($routeName));

    $response->assertOk();
    $response->assertSeeInOrder(['href="'.route($routeName).'"', 'aria-current="page"'], false);
    expect(substr_count($response->getContent(), 'aria-current="page"'))->toBe(2);
})->with([
    'lecturers' => 'public.lecturers',
    'classes' => 'public.classes',
    'apply' => 'public.apply',
]);
