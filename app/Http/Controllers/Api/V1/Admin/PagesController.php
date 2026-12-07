<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Content\DeletePage;
use App\Agovena\Content\PageSlug;
use App\Agovena\Content\SavePage;
use App\Http\Resources\Api\V1\Admin\AdminPageResource;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Content pages with the Admin page editor rules: a reserved-word-safe unique
 * slug, draft or published, and an HTML body cleaned by the page sanitizer.
 * Pages have one language, exactly as in Admin.
 */
final class PagesController
{
    private const FIELDS = ['title', 'slug', 'body', 'status'];

    /** Generous ceiling against oversized bodies; Admin pages are far smaller. */
    private const BODY_MAX_LENGTH = 200000;

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(['draft', 'published'])]]);
        $query = Page::query();
        if (($filters['status'] ?? null) !== null) {
            $query->where('status', $filters['status']);
        }

        return AdminPageResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['title', 'slug'],
            ['id', 'title', 'slug', 'status', 'created_at', 'updated_at'],
            'title',
        ));
    }

    public function show(Page $page): AdminPageResource
    {
        return new AdminPageResource($page);
    }

    public function store(Request $request, SavePage $save): JsonResponse
    {
        $input = array_merge(['status' => 'draft'], $request->only(self::FIELDS));
        $page = $save->create($this->validated($input, null));

        return (new AdminPageResource($page))->response()->setStatusCode(201);
    }

    public function update(Request $request, Page $page, SavePage $save): AdminPageResource
    {
        $input = array_merge([
            'title' => $page->title,
            'slug' => $page->slug,
            'status' => $page->status,
        ], $request->only(self::FIELDS));
        if (! $request->exists('body')) {
            unset($input['body']);
        }
        $data = $this->validated($input, (int) $page->id);
        if (! array_key_exists('body', $data) && ($page->body_format ?? 'plain') !== 'html') {
            // Keep the stored format when only metadata changes on an older plain-text page.
            unset($data['body_format']);
        }
        $save->update((int) $page->id, $data);

        return new AdminPageResource($page->refresh());
    }

    public function destroy(Page $page, DeletePage $delete): JsonResponse
    {
        $delete->handle((int) $page->id);

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{title: string, slug: string, body?: string|null, body_format?: string, status: string}
     */
    private function validated(array $input, ?int $ignoreId): array
    {
        if (trim((string) ($input['slug'] ?? '')) === '' && is_string($input['title'] ?? null)) {
            $input['slug'] = Str::slug($input['title']);
        }

        $data = validator($input, [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:'.PageSlug::VALIDATION_PATTERN, Rule::unique('pages', 'slug')->ignore($ignoreId)],
            'body' => ['nullable', 'string', 'max:'.self::BODY_MAX_LENGTH],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ])->validate();

        $payload = [
            'title' => (string) $data['title'],
            'slug' => (string) $data['slug'],
            'status' => (string) $data['status'],
            'body_format' => 'html',
        ];
        if (array_key_exists('body', $data)) {
            $payload['body'] = $data['body'] === null ? null : (string) $data['body'];
        }

        return $payload;
    }
}
