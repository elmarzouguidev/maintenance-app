<?php

use App\Support\Stock\Quantity;

/*
 * L-2: stock quantity arithmetic is exact fixed-point (bcmath), not float. These guard the helpers
 * directly so a regression to float math is caught even if service-level tests pass by luck.
 */

it('adds decimals without floating-point drift', function () {
    expect(Quantity::add('0.10', '0.20'))->toBe('0.30')
        ->and(Quantity::add('0.1', '0.2'))->toBe('0.30');
});

it('subtracts and compares exactly', function () {
    expect(Quantity::sub('10', '3.33'))->toBe('6.67')
        ->and(Quantity::cmp('5', '5.00'))->toBe(0)
        ->and(Quantity::gt('0.01', 0))->toBeTrue()
        ->and(Quantity::lt('0', '0.01'))->toBeTrue();
});

it('clamps and normalizes to scale 2', function () {
    expect(Quantity::clamp(100, '0', '6'))->toBe('6.00')
        ->and(Quantity::clamp(-5, '0', '6'))->toBe('0.00')
        ->and(Quantity::of(null))->toBe('0.00')
        ->and(Quantity::of('5'))->toBe('5.00');
});

it('is positive only above zero', function () {
    expect(Quantity::isPositive('0.00'))->toBeFalse()
        ->and(Quantity::isPositive('0.01'))->toBeTrue()
        ->and(Quantity::isPositive(0))->toBeFalse();
});
