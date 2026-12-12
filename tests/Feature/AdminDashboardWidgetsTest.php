<?php

use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\PlaysChart;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser());
});

it('renders the dashboard stats widget', function () {
    Livewire::test(DashboardStats::class)->assertOk()->assertSee('Players');
});

it('renders the plays chart widget', function () {
    Livewire::test(PlaysChart::class)->assertOk()->assertSee('Plays per day');
});
