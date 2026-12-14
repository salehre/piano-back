<?php

namespace Tests\Feature;

use App\Models\BlogComment;
use App\Models\BlogPost;
use App\Models\BlogTerm;
use App\Models\User;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class BlogTermsAndCommentsTest extends TestCase
{
    use ActsAsSpa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSpa();
    }

    private function loginAs(string $phone, string $status = UserStatus::USER, ?string $name = null): User
    {
        $user = $this->makeUser($phone);
        $user->status = $status;
        if ($name !== null) {
            $user->display_name = $name;
        }
        $user->save();
        $this->actAs($user);

        return $user;
    }

    private function makeTag(string $slug, array $names = ['en' => 'Ear training']): BlogTerm
    {
        $term = BlogTerm::create(['kind' => 'tag', 'slug' => $slug, 'sort_order' => 0]);
        foreach ($names as $locale => $name) {
            $term->translations()->create(['locale' => $locale, 'name' => $name]);
        }

        return $term;
    }

    /** مقاله‌ی منتشرشده با ترجمه‌ی انگلیسی */
    private function makePost(string $slug = 'hello', string $category = 'tips', array $over = []): BlogPost
    {
        $post = BlogPost::create($over + ['slug' => $slug, 'tag' => $category, 'read_minutes' => 3, 'published_at' => today()]);
        $post->translations()->create(['locale' => 'en', 'title' => 'Hello', 'excerpt' => 'Excerpt', 'content' => [['type' => 'p', 'text' => 'Body']]]);

        return $post;
    }

    private function postBody(array $over = []): array
    {
        return $over + [
            'slug' => 'new-post', 'tag' => 'tips', 'tags' => [], 'commentsEnabled' => true, 'readMinutes' => 3, 'status' => 'published', 'publishedAt' => null,
            'translations' => ['en' => ['title' => 'New', 'excerpt' => 'Short', 'content' => [['type' => 'p', 'text' => 'Text']]]],
        ];
    }

    public function test_only_admins_reach_the_admin_endpoints(): void
    {
        $this->getJson('/api/admin/blog-terms/category')->assertUnauthorized();
        $this->getJson('/api/admin/blog-comments')->assertUnauthorized();

        $this->loginAs('09120000051');
        $this->getJson('/api/admin/blog-terms/category')->assertForbidden();
        $this->getJson('/api/admin/blog-comments')->assertForbidden();

        $this->loginAs('09120000052', UserStatus::SUPPORT);
        $this->getJson('/api/admin/blog-terms/tag')->assertForbidden();
        $this->postJson('/api/admin/blog-terms/tag', ['slug' => 'x', 'names' => ['en' => 'X']])->assertForbidden();
        $this->patchJson('/api/admin/blog-comments/1', ['status' => 'approved'])->assertForbidden();
    }

    public function test_the_four_old_fixed_tags_became_editable_categories(): void
    {
        $this->loginAs('09120000053', UserStatus::ADMIN);
        $res = $this->getJson('/api/admin/blog-terms/category')->assertOk();
        $this->assertSame(['beginners', 'guides', 'tips', 'practice'], array_column($res->json('data'), 'slug'));
        $res->assertJsonPath('data.2.names.en', 'Tips')->assertJsonPath('data.0.names.fa', 'مبتدی‌ها')->assertJsonPath('limits.slug', 20);
        $this->getJson('/api/admin/blog-terms/tag')->assertOk()->assertJsonPath('data', [])->assertJsonPath('limits.slug', 40);
    }

    public function test_admin_manages_categories_and_tags(): void
    {
        $this->loginAs('09120000054', UserStatus::ADMIN);

        $id = $this->postJson('/api/admin/blog-terms/tag', ['slug' => 'ear-training', 'sortOrder' => 1, 'names' => ['en' => 'Ear training', 'fa' => 'تمرین گوش']])
            ->assertCreated()->assertJsonPath('item.slug', 'ear-training')->assertJsonPath('item.names.fa', 'تمرین گوش')->assertJsonPath('item.postCount', 0)->json('item.id');

        $this->postJson('/api/admin/blog-terms/tag', ['slug' => 'ear-training', 'names' => ['en' => 'Again']])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blogTerms.slugTaken');
        // اسلاگ تکراری فقط داخل همون نوع مهمه
        $this->postJson('/api/admin/blog-terms/category', ['slug' => 'ear-training', 'names' => ['en' => 'Ear']])->assertCreated();
        $this->postJson('/api/admin/blog-terms/category', ['slug' => str_repeat('a', 21), 'names' => ['en' => 'Long']])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blogTerms.slug');
        $this->postJson('/api/admin/blog-terms/category', ['slug' => 'nameless', 'names' => []])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blogTerms.noName');

        $this->putJson("/api/admin/blog-terms/tag/$id", ['slug' => 'ear', 'sortOrder' => 2, 'names' => ['en' => 'Ear']])->assertOk()
            ->assertJsonPath('item.slug', 'ear')->assertJsonPath('item.sortOrder', 2)->assertJsonMissingPath('item.names.fa');
        $this->putJson('/api/admin/blog-terms/tag/99999', ['slug' => 'x', 'names' => ['en' => 'X']])->assertNotFound();
        // یک برچسب با آیدی یک دسته‌بندی ویرایش نمی‌شه
        $categoryId = BlogTerm::where('kind', 'category')->value('id');
        $this->putJson("/api/admin/blog-terms/tag/$categoryId", ['slug' => 'x', 'names' => ['en' => 'X']])->assertNotFound();

        $this->deleteJson("/api/admin/blog-terms/tag/$id")->assertNoContent();
        $this->deleteJson("/api/admin/blog-terms/tag/$id")->assertNotFound();
    }

    public function test_renaming_a_category_slug_moves_its_posts_and_a_used_category_cannot_be_deleted(): void
    {
        $this->loginAs('09120000055', UserStatus::ADMIN);
        $this->makePost('p1', 'tips');
        $tips = BlogTerm::where('kind', 'category')->where('slug', 'tips')->firstOrFail();

        $this->deleteJson("/api/admin/blog-terms/category/{$tips->id}")->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blogTerms.inUse')->assertJsonPath('error.params.count', 1);

        $this->putJson("/api/admin/blog-terms/category/{$tips->id}", ['slug' => 'advice', 'names' => ['en' => 'Advice']])->assertOk()->assertJsonPath('item.postCount', 1);
        $this->assertSame('advice', BlogPost::where('slug', 'p1')->value('tag'));
    }

    public function test_posts_take_a_category_and_tags_and_the_site_can_filter_by_them(): void
    {
        $this->loginAs('09120000056', UserStatus::ADMIN);
        $this->makeTag('ear-training');

        $this->postJson('/api/admin/blog-posts', $this->postBody(['tags' => ['ear-training'], 'commentsEnabled' => false]))->assertCreated()
            ->assertJsonPath('post.tag', 'tips')->assertJsonPath('post.tags', ['ear-training'])->assertJsonPath('post.commentsEnabled', false);
        $this->postJson('/api/admin/blog-posts', $this->postBody(['slug' => 'other-post', 'tag' => 'guides']))->assertCreated()->assertJsonPath('post.tags', []);

        $list = $this->getJson('/api/blog?locale=en')->assertOk();
        $this->assertCount(2, $list->json());

        $tagged = $this->getJson('/api/blog?locale=en&tag=ear-training')->assertOk();
        $this->assertSame(['new-post'], array_column($tagged->json(), 'slug'));
        $tagged->assertJsonPath('0.category.name', 'Tips')->assertJsonPath('0.tags.0.name', 'Ear training')->assertJsonPath('0.tag', 'tips');

        $this->assertSame(['other-post'], array_column($this->getJson('/api/blog?locale=en&category=guides')->json(), 'slug'));
        $this->assertSame([], $this->getJson('/api/blog?locale=en&tag=nope')->json());

        $terms = $this->getJson('/api/blog/terms?locale=en')->assertOk();
        $this->assertSame(['guides', 'tips'], array_column($terms->json('categories'), 'slug')); // فقط دسته‌بندی‌های دارای مقاله، به ترتیب
        $terms->assertJsonPath('tags.0.slug', 'ear-training')->assertJsonPath('tags.0.count', 1)->assertJsonPath('categories.1.name', 'Tips');
        // زبانی که مقاله‌ای نداره، چیزی نشون نمی‌ده
        $this->assertSame([], $this->getJson('/api/blog/terms?locale=tr')->json('categories'));

        $this->getJson('/api/blog/new-post?locale=en')->assertOk()->assertJsonPath('commentsEnabled', false)->assertJsonPath('tags.0.slug', 'ear-training');
    }

    public function test_invalid_category_or_tags_on_a_post_are_rejected(): void
    {
        $this->loginAs('09120000057', UserStatus::ADMIN);
        $this->makeTag('known');

        $this->postJson('/api/admin/blog-posts', $this->postBody(['tag' => 'not-a-category']))->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blog.tagInvalid');
        $this->postJson('/api/admin/blog-posts', $this->postBody(['tags' => ['unknown']]))->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blog.tagsInvalid');
        $this->postJson('/api/admin/blog-posts', $this->postBody(['tags' => 'known']))->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blog.tagsInvalid');
        $this->postJson('/api/admin/blog-posts', $this->postBody(['commentsEnabled' => 'yes']))->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.invalid');
        // یک دسته‌بندی به‌عنوان برچسب قبول نمی‌شه
        $this->postJson('/api/admin/blog-posts', $this->postBody(['tags' => ['tips']]))->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.blog.tagsInvalid');
        $this->assertSame(0, BlogPost::count());

        // بدون tags و commentsEnabled هم کار می‌کنه (فرانت قدیمی)
        $body = $this->postBody();
        unset($body['tags'], $body['commentsEnabled']);
        $this->postJson('/api/admin/blog-posts', $body)->assertCreated()->assertJsonPath('post.commentsEnabled', true)->assertJsonPath('post.tags', []);
    }

    public function test_a_user_comment_waits_for_approval_then_shows_up(): void
    {
        $this->makePost();

        $this->postJson('/api/blog/hello/comments', ['body' => 'Nice post'])->assertUnauthorized();

        $this->loginAs('09120000058', UserStatus::USER, 'Sara');
        $this->postJson('/api/blog/hello/comments', ['body' => '  Nice post  '])->assertCreated()->assertJsonPath('status', 'pending');
        $id = BlogComment::firstOrFail()->id;
        $this->assertSame('Nice post', BlogComment::firstOrFail()->body);

        $this->getJson('/api/blog/hello/comments')->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('comments', []);

        $this->loginAs('09120000059', UserStatus::ADMIN);
        $this->getJson('/api/admin/blog-comments?status=pending')->assertOk()
            ->assertJsonPath('counts.pending', 1)->assertJsonPath('data.0.body', 'Nice post')->assertJsonPath('data.0.post.slug', 'hello')
            ->assertJsonPath('data.0.post.title', 'Hello')->assertJsonPath('data.0.user.displayName', 'Sara');
        $this->patchJson("/api/admin/blog-comments/$id", ['status' => 'approved'])->assertOk()->assertJsonPath('item.status', 'approved');

        $public = $this->getJson('/api/blog/hello/comments')->assertOk();
        $public->assertJsonPath('comments.0.author', 'Sara')->assertJsonPath('comments.0.body', 'Nice post');
        $this->assertStringNotContainsString('09120000058', $public->getContent()); // شماره‌ی تلفن هیچ‌وقت لو نمی‌ره

        $this->patchJson("/api/admin/blog-comments/$id", ['status' => 'rejected'])->assertOk();
        $this->assertSame([], $this->getJson('/api/blog/hello/comments')->json('comments'));
        $this->patchJson("/api/admin/blog-comments/$id", ['status' => 'spam'])->assertStatus(422);

        $this->deleteJson("/api/admin/blog-comments/$id")->assertNoContent();
        $this->assertSame(0, BlogComment::count());
        $this->deleteJson("/api/admin/blog-comments/$id")->assertNotFound();
    }

    public function test_staff_comments_are_published_immediately(): void
    {
        $this->makePost();
        $this->loginAs('09120000060', UserStatus::ADMIN, 'Editor');
        $this->postJson('/api/blog/hello/comments', ['body' => 'Thanks for reading'])->assertCreated()->assertJsonPath('status', 'approved');
        $this->getJson('/api/blog/hello/comments')->assertJsonPath('comments.0.author', 'Editor');
    }

    // نوشتن نظر throttle:5,1 داره و throttle همه‌ی درخواست‌ها (حتی ردشده‌ها) رو می‌شمره؛ برای همین هر تست حداکثر ۵ درخواست POST می‌زنه

    public function test_comment_text_is_validated(): void
    {
        $this->makePost();
        $this->loginAs('09120000061');

        $this->postJson('/api/blog/hello/comments', ['body' => 'a'])->assertStatus(422)->assertJsonPath('error.key', 'blog.commentInvalid');
        $this->postJson('/api/blog/hello/comments', ['body' => str_repeat('a', 1001)])->assertStatus(422)->assertJsonPath('error.key', 'blog.commentInvalid');
        $this->postJson('/api/blog/hello/comments', [])->assertStatus(422)->assertJsonPath('error.key', 'blog.commentInvalid');
        $this->assertSame(0, BlogComment::count());
    }

    public function test_closed_draft_and_missing_posts_take_no_comments(): void
    {
        $this->makePost('closed', 'tips', ['comments_enabled' => false]);
        $this->makePost('draft', 'tips', ['published_at' => null]);
        $this->loginAs('09120000063');

        $this->postJson('/api/blog/closed/comments', ['body' => 'Hello there'])->assertStatus(422)->assertJsonPath('error.key', 'blog.commentsClosed');
        $this->postJson('/api/blog/draft/comments', ['body' => 'Hello there'])->assertNotFound();
        $this->postJson('/api/blog/nope/comments', ['body' => 'Hello there'])->assertNotFound();
        $this->getJson('/api/blog/closed/comments')->assertOk()->assertJsonPath('enabled', false);
        $this->getJson('/api/blog/draft/comments')->assertNotFound();
        $this->assertSame(0, BlogComment::count());
    }

    public function test_a_user_cannot_pile_up_pending_comments(): void
    {
        $post = $this->makePost();
        $user = $this->loginAs('09120000064');
        for ($i = 0; $i < 5; $i++) {
            BlogComment::create(['blog_post_id' => $post->id, 'user_id' => $user->id, 'body' => "Pending $i", 'status' => 'pending']);
        }

        $this->postJson('/api/blog/hello/comments', ['body' => 'One more'])->assertStatus(422)->assertJsonPath('error.key', 'blog.tooManyPending')->assertJsonPath('error.params.max', 5);

        // نظر تأییدشده جزو سقف نیست: بعد از تأیید یکی از نظرها، دوباره می‌تونه بنویسه
        BlogComment::first()->update(['status' => 'approved']);
        $this->postJson('/api/blog/hello/comments', ['body' => 'Now it works'])->assertCreated();
    }

    public function test_deleting_a_post_removes_its_comments_and_tag_links(): void
    {
        $this->loginAs('09120000062', UserStatus::ADMIN);
        $tag = $this->makeTag('ear-training');
        $post = $this->makePost();
        $post->tags()->attach($tag->id);
        BlogComment::create(['blog_post_id' => $post->id, 'user_id' => User::first()->id, 'body' => 'Bye', 'status' => 'approved']);

        $this->deleteJson("/api/admin/blog-posts/{$post->id}")->assertNoContent();
        $this->assertSame(0, BlogComment::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('blog_post_term')->count());
        $this->assertNotNull(BlogTerm::find($tag->id)); // خود برچسب می‌مونه
    }
}
