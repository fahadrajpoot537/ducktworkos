<?php

declare(strict_types=1);

use App\Support\Dates\CalendarDate;

it('formats the same instant as the same calendar day in the application timezone', function () {
    config(['app.timezone' => 'UTC']);

    $utc = '2027-01-03T21:48:39+00:00';
    $offset = '2027-01-04T02:48:39+05:00';

    expect(CalendarDate::format($utc))->toBe('3 Jan 2027')
        ->and(CalendarDate::format($offset))->toBe(CalendarDate::format($utc))
        ->and(CalendarDate::format(null))->toBe('n/a');
});
