<?php

class ARM_Access
{

    public function __construct()
    {
    }

    /**
     * Hide admin menus based on settings
     */
    public function restrict_admin_menus()
    {
        if (current_user_can('administrator')) {
            return;
        }

        $user = wp_get_current_user();
        $user_roles = $user->roles;
        $restrictions = get_option('arm_role_restrictions', []);

        foreach ($user_roles as $role) {
            if (isset($restrictions[$role]) && is_array($restrictions[$role])) {
                foreach ($restrictions[$role] as $menu_slug) {
                    if (strpos($menu_slug, '|') !== false) {
                        // It's a submenu: parent|child
                        $parts = explode('|', $menu_slug);
                        if (count($parts) == 2) {
                            remove_submenu_page($parts[0], $parts[1]);
                        }
                    } else {
                        // It's a top level menu
                        remove_menu_page($menu_slug);
                    }
                }
            }
        }
    }

    /**
     * Redirect unauthorized pages
     */
    public function restrict_admin_pages()
    {
        if (current_user_can('administrator') || wp_doing_ajax()) {
            return;
        }

        $user = wp_get_current_user();
        $user_roles = $user->roles;
        $restrictions = get_option('arm_role_restrictions', []);

        $restricted_slugs = [];
        foreach ($user_roles as $role) {
            if (isset($restrictions[$role]) && is_array($restrictions[$role])) {
                $restricted_slugs = array_merge($restricted_slugs, $restrictions[$role]);
            }
        }

        if (empty($restricted_slugs)) {
            return;
        }

        global $pagenow;
        $current_url = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';

        foreach ($restricted_slugs as $slug) {
            $check_slug = $slug;

            // If it's a submenu, we only care about the child part for the redirect check
            // BUT, sometimes child slug is 'admin.php?page=foo', sometimes 'edit.php'
            if (strpos($slug, '|') !== false) {
                $parts = explode('|', $slug);
                $check_slug = $parts[1];
            }

            // Check for standard PHP files
            if (strpos($check_slug, '.php') !== false) {
                // Exact match on filename (e.g. edit.php)
                if ($pagenow === $check_slug) {
                    $this->do_redirect();
                }
            } else {
                // Check for plugin pages (admin.php?page=slug)
                if (isset($_GET['page']) && $_GET['page'] === $check_slug) {
                    $this->do_redirect();
                }
            }
        }
    }

    private function do_redirect()
    {
        global $menu;

        // Default fallback
        $redirect_url = admin_url('profile.php');

        // Try to find the first available menu item
        if (!empty($menu) && is_array($menu)) {
            foreach ($menu as $item) {
                if (!empty($item[0]) && !empty($item[2])) {
                    // Skip separators
                    if (strpos($item[2], 'separator') !== false) {
                        continue;
                    }

                    // Found a valid menu item
                    $slug = $item[2];
                    if (strpos($slug, '.php') !== false) {
                        $redirect_url = admin_url($slug);
                    } else {
                        $redirect_url = admin_url('admin.php?page=' . $slug);
                    }
                    break;
                }
            }
        }

        // Prevent infinite loop if we are already on the redirect target
        $current_url = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        // Normalize URLs for comparison
        $redirect_path = wp_parse_url($redirect_url, PHP_URL_PATH);
        $redirect_query = wp_parse_url($redirect_url, PHP_URL_QUERY);

        // Simple check: if current URI contains the redirect target
        if (strpos($current_url, $redirect_path) !== false) {
            if ($redirect_query) {
                if (strpos($current_url, $redirect_query) !== false) {
                    // We are already here. Stop redirecting.
                    return;
                }
            } else {
                // No query in redirect, and path matches.
                // But wait, if we are here, it means we triggered the restriction check.
                // If the "safe" page is ALSO restricted, we have a problem.
                // But we are getting $menu from globals, which should have had restricted items REMOVED by restrict_admin_menus.
                // So the first item in $menu SHOULD be safe.
                return;
            }
        }

        wp_safe_redirect($redirect_url);
        exit;
    }
}
