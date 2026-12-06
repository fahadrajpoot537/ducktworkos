<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SkillController extends Controller
{
    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('create', Skill::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);
        $slug = Str::slug($data['name']);

        if (Skill::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'That skill already exists.']);
        }

        $skill = Skill::query()->create([
            'name' => $data['name'],
            'slug' => $slug,
            'category' => $data['category'] ?? null,
            'is_active' => true,
        ]);
        $audit->log('skills.created', 'Added a skill.', $skill);

        return back()->with('success', 'Skill added.');
    }

    public function update(Request $request, Skill $skill, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $skill);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:80'],
            'is_active' => ['required', 'boolean'],
        ]);
        $skill->update([
            'name' => $data['name'],
            'category' => $data['category'] ?? null,
            'is_active' => $data['is_active'],
        ]);
        $audit->log('skills.updated', 'Updated a skill.', $skill);

        return back()->with('success', 'Skill updated.');
    }
}
