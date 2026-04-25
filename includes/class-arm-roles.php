<?php

class ARM_Roles
{

    public function __construct()
    {
        // No hooks needed here directly, methods called by Admin class
    }

    /**
     * Create a new role
     *
     * @param string $role_name Display Name
     * @param string $role_slug Role ID (slug)
     * @param string $copy_from Role ID to copy capabilities from
     * @return WP_Role|null
     */
    public function create_role($role_name, $role_slug, $copy_from = '')
    {
        $capabilities = [];
        if (!empty($copy_from)) {
            $role = get_role($copy_from);
            if ($role) {
                $capabilities = $role->capabilities;
            }
        } else {
            // Default to read only if no role copied
            $capabilities = ['read' => true];
        }

        return add_role($role_slug, $role_name, $capabilities);
    }

    /**
     * Delete a role
     *
     * @param string $role_slug
     */
    public function delete_role($role_slug)
    {
        // Prevent deleting default roles
        $default_roles = ['administrator', 'editor', 'author', 'contributor', 'subscriber'];
        if (in_array($role_slug, $default_roles)) {
            return false;
        }
        remove_role($role_slug);
        return true;
    }

    /**
     * Get all editable roles excluding administrator
     */
    public function get_editable_roles()
    {
        global $wp_roles;
        $all_roles = $wp_roles->roles;
        $editable_roles = apply_filters('editable_roles', $all_roles);

        if (isset($editable_roles['administrator'])) {
            unset($editable_roles['administrator']);
        }

        return $editable_roles;
    }
}
