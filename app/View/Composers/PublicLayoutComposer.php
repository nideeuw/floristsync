<?php

namespace App\View\Composers;

use App\Models\User;
use App\Services\CartService;
use App\Services\MenuPermissionService;
use App\Services\NotificationService;
use App\Services\SettingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Data public-layout needs on every page: cart badge, notification bell,
 * header menu links and footer store info. Registered after MenuComposer,
 * so it filters the menuLinks that one already shared.
 *
 * Settings are not cached again here: SettingService already caches them
 * and clears that cache on save, so another layer would only delay edits.
 * MenuPermissionService::can() is already cached for an hour.
 */
class PublicLayoutComposer
{
    /** Short, because stock changes the cart count. */
    private const CART_TTL = 30;

    /** Short, because reading a notification lowers the count. */
    private const UNREAD_TTL = 15;

    public function __construct(
        private CartService $cart,
        private MenuPermissionService $menuPermissions,
        private NotificationService $notifications,
        private SettingService $settings,
    ) {}

    public function compose(View $view): void
    {
        $user = Auth::user();

        $bellHref = $user && $user->role_id && $this->menuPermissions->can($user->role_id, 'notifications', 'view')
            ? route('notifications')
            : null;

        $menuLinks = collect($view->getData()['menuLinks'] ?? [])
            ->reject(fn ($menu) => $bellHref && $menu->url_link === 'notifications')
            ->values();

        $view->with([
            'cartCount' => $this->cartCount(),
            'bellHref' => $bellHref,
            'unreadCount' => $bellHref ? $this->unreadCount($user) : 0,
            'menuLinks' => $menuLinks,
            'storeWhatsapp' => $this->settings->whatsappNumber(),
            'openingLines' => $this->settings->openingHoursSummary(),
            'storeLocation' => $this->settings->storeLocation(),
        ]);
    }

    /**
     * Keyed by the cart contents, so adding or removing an item changes the key
     * and the badge is never stale after a cart action. Only stock changes wait for the TTL.
     */
    private function cartCount(): int
    {
        $cart = $this->cart->raw();

        if (! $cart) {
            return 0;
        }

        ksort($cart);

        return (int) Cache::remember(
            'layout.cart_count.'.md5(json_encode($cart)),
            self::CART_TTL,
            fn () => $this->cart->count()
        );
    }

    private function unreadCount(User $user): int
    {
        return (int) Cache::remember(
            "layout.unread_count.{$user->id}",
            self::UNREAD_TTL,
            fn () => $this->notifications->unreadCount($user)
        );
    }
}
