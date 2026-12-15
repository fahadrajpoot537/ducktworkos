<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Visit {{ $record['due_date'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #011441; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border-bottom: 1px solid #e4e7ee; text-align: left; padding: 6px; }
        img { max-width: 240px; margin-top: 8px; }
    </style>
</head>
<body>
    <h1>Visit completion</h1>
    <p>Agreement {{ $record['agreement'] }} · Due {{ $record['due_date'] }}</p>
    <p>Unit {{ $record['unit'] }} · {{ $record['status_label'] }}</p>
    <h2>Summary</h2>
    <p>{{ $record['summary'] }}</p>
    <h2>Checklist</h2>
    <table>
        <thead><tr><th>Item</th><th>Result</th></tr></thead>
        <tbody>
            @forelse ($record['checklist'] as $item)
                <tr><td>{{ $item['label'] }}</td><td>{{ $item['result'] }}</td></tr>
            @empty
                <tr><td colspan="2">No checklist answers.</td></tr>
            @endforelse
        </tbody>
    </table>
    <h2>Photos</h2>
    @forelse ($record['photos'] as $photo)
        <p>{{ $photo['name'] }}</p>
        @if (is_string($photo['image']) && $photo['image'] !== '')
            <img src="{{ $photo['image'] }}" alt="">
        @endif
    @empty
        <p>No photos.</p>
    @endforelse
    <h2>Signature</h2>
    @if (is_array($record['signature']))
        <p>{{ $record['signature']['name'] }}</p>
        @if (is_string($record['signature']['image']) && $record['signature']['image'] !== '')
            <img src="{{ $record['signature']['image'] }}" alt="">
        @endif
    @else
        <p>No signature.</p>
    @endif
</body>
</html>
