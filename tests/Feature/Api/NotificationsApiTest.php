<?php

namespace Tests\Feature\Api;

use App\Models\AppNotification;
use App\Models\Role;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithApiTokens;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class NotificationsApiTest extends TestCase
{
    use InteractsWithApiTokens;
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    private const ITEM_KEYS = ['id', 'title', 'message', 'type', 'link', 'is_read', 'created_at'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();
    }

    private function notify(User $user, string $title = 'Hello'): AppNotification
    {
        app(NotificationService::class)->notifyUser($user->id, $title, 'Body of '.$title);

        return AppNotification::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_list_needs_a_token(): void
    {
        $this->api('GET', '/api/v1/notifications')->assertUnauthorized();
    }

    public function test_list_needs_the_notifications_read_ability(): void
    {
        $token = $this->tokenWithoutAbility($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/notifications', $token)->assertForbidden();
    }

    public function test_list_rejects_bad_input(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/notifications?status=archived', $token)
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->api('GET', '/api/v1/notifications?per_page=0', $token)
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
    }

    public function test_list_returns_the_exact_keys_and_only_own_notifications(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $other = $this->userForRole(Role::MEMBER);
        $this->notify($me, 'Mine');
        $this->notify($other, 'Theirs');

        $response = $this->api('GET', '/api/v1/notifications', $this->tokenFor($me))->assertOk();

        $response->assertJsonStructure([
            'data',
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'per_page', 'total', 'unread_count'],
        ]);
        $this->assertSame(1, $response->json('meta.total'));
        $this->assertSame(1, $response->json('meta.unread_count'));
        $this->assertKeys(self::ITEM_KEYS, $response->json('data.0'));
        $this->assertSame('Mine', $response->json('data.0.title'));
    }

    public function test_list_filters_by_read_status(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $this->notify($me, 'Old')->update(['is_read' => true]);
        $this->notify($me, 'New');
        $token = $this->tokenFor($me);

        $unread = $this->api('GET', '/api/v1/notifications?status=unread', $token)->assertOk();
        $read = $this->api('GET', '/api/v1/notifications?status=read', $token)->assertOk();

        $this->assertSame(['New'], collect($unread->json('data'))->pluck('title')->all());
        $this->assertSame(['Old'], collect($read->json('data'))->pluck('title')->all());
    }

    public function test_list_per_page_is_capped_at_fifty(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $this->notify($me);

        $this->api('GET', '/api/v1/notifications?per_page=500', $this->tokenFor($me))
            ->assertOk()
            ->assertJsonPath('meta.per_page', 50);
    }

    public function test_every_role_can_list_notifications(): void
    {
        foreach ([Role::MEMBER, Role::ADMIN_ORDER, Role::ADMIN_INVENTORY, Role::CASHIER, Role::OWNER] as $role) {
            $this->api('GET', '/api/v1/notifications', $this->tokenFor($this->userForRole($role)))->assertOk();
        }
    }

    public function test_mark_read_needs_a_token(): void
    {
        $notification = $this->notify($this->userForRole(Role::MEMBER));

        $this->api('PATCH', '/api/v1/notifications/'.$notification->id.'/read')->assertUnauthorized();
    }

    public function test_mark_read_needs_the_notifications_write_ability(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $notification = $this->notify($me);
        $token = $this->tokenFor($me, ['notifications:read']);

        $this->api('PATCH', '/api/v1/notifications/'.$notification->id.'/read', $token)->assertForbidden();
        $this->assertFalse($notification->fresh()->is_read);
    }

    public function test_mark_read_answers_404_for_another_users_missing_and_non_numeric_ids(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $theirs = $this->notify($this->userForRole(Role::MEMBER));
        $token = $this->tokenFor($me);

        $foreign = $this->api('PATCH', '/api/v1/notifications/'.$theirs->id.'/read', $token)->assertNotFound();
        $missing = $this->api('PATCH', '/api/v1/notifications/999999/read', $token)->assertNotFound();
        $this->api('PATCH', '/api/v1/notifications/abc/read', $token)->assertNotFound();

        // A foreign id must look exactly like a missing one.
        $this->assertSame($missing->json('message'), $foreign->json('message'));
        $this->assertFalse($theirs->fresh()->is_read);
    }

    public function test_mark_read_returns_the_exact_keys_and_records_who_did_it(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $notification = $this->notify($me);

        $response = $this->api('PATCH', '/api/v1/notifications/'.$notification->id.'/read', $this->tokenFor($me))
            ->assertOk();

        $this->assertKeys(['data'], $response->json());
        $this->assertKeys(self::ITEM_KEYS, $response->json('data'));
        $this->assertTrue($response->json('data.is_read'));
        $this->assertTrue($notification->fresh()->is_read);
        $this->assertSame($me->id, (int) $notification->fresh()->modified_by);
    }
}
