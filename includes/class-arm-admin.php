<?php

class ARM_Admin
{

    private $roles_manager;

    public function __construct()
    {
        require_once plugin_dir_path(__FILE__) . 'class-arm-roles.php';
        $this->roles_manager = new ARM_Roles();
    }

    public function enqueue_styles()
    {
        wp_enqueue_style('arm-admin-css', ARM_PLUGIN_URL . 'assets/css/admin.css', array(), '1.0.1');
    }

    public function handle_export()
    {
        if (isset($_POST['arm_export_settings']) && check_admin_referer('arm_export_nonce')) {
            $roles = get_option('wp_user_roles');
            $restrictions = get_option('arm_role_restrictions', []);

            $data = [
                'roles' => $roles,
                'restrictions' => $restrictions,
                'timestamp' => time(),
                'version' => '2.0'
            ];

            $json = json_encode($data, JSON_PRETTY_PRINT);
            $filename = 'arm-settings-export-' . gmdate('Y-m-d') . '.json';

            header('Content-Description: File Transfer');
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename=' . $filename);
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . strlen($json));
            echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            exit;
        }
    }

    public function enqueue_scripts()
    {
        // Enqueue scripts if needed
    }

    public function add_settings_link($links)
    {
        $settings_link = '<a href="admin.php?page=arm-settings">Settings</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    public function add_plugin_admin_menu()
    {
        add_menu_page(
            'Advanced Role Manager',
            'Role Manager',
            'manage_options',
            'arm-settings',
            array($this, 'display_plugin_admin_page'),
            'dashicons-shield-alt',
            99
        );
    }

    public function display_plugin_admin_page()
    {
        $active_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'roles';
        ?>
        <div class="wrap arm-wrap">
            <div class="arm-header">
                <h1>Advanced Role Manager</h1>
            </div>
            
            <h2 class="nav-tab-wrapper arm-nav-tab-wrapper">
                <a href="?page=arm-settings&tab=roles"
                    class="nav-tab arm-nav-tab <?php echo $active_tab == 'roles' ? 'nav-tab-active arm-nav-tab-active' : ''; ?>">Role Manager</a>
                <a href="?page=arm-settings&tab=access"
                    class="nav-tab arm-nav-tab <?php echo $active_tab == 'access' ? 'nav-tab-active arm-nav-tab-active' : ''; ?>">Access Control</a>
                <a href="?page=arm-settings&tab=import_export"
                    class="nav-tab arm-nav-tab <?php echo $active_tab == 'import_export' ? 'nav-tab-active arm-nav-tab-active' : ''; ?>">Import/Export</a>
                <a href="?page=arm-settings&tab=general"
                    class="nav-tab arm-nav-tab <?php echo $active_tab == 'general' ? 'nav-tab-active arm-nav-tab-active' : ''; ?>">General</a>
            </h2>

            <?php
            if ($active_tab == 'roles') {
                $this->render_roles_tab();
            } elseif ($active_tab == 'access') {
                $this->render_access_tab();
            } elseif ($active_tab == 'import_export') {
                $this->render_import_export_tab();
            } elseif ($active_tab == 'general') {
                $this->render_general_tab();
            }
            ?>
        </div>
        <?php
    }

    private function render_general_tab()
    {
        if (isset($_POST['arm_save_general']) && check_admin_referer('arm_save_general_nonce')) {
            $delete_data = isset($_POST['arm_delete_data_on_uninstall']) ? 1 : 0;
            update_option('arm_delete_data_on_uninstall', $delete_data);
            echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
        }

        $delete_data = get_option('arm_delete_data_on_uninstall', 0);
        ?>
        <div class="arm-card">
            <h3>General Settings</h3>
            <form method="post">
                <?php wp_nonce_field('arm_save_general_nonce'); ?>
                
                <div class="arm-form-group">
                    <label for="arm_delete_data_on_uninstall">
                        <input type="checkbox" name="arm_delete_data_on_uninstall" id="arm_delete_data_on_uninstall" value="1" <?php checked($delete_data, 1); ?>>
                        Delete all plugin data on uninstall
                    </label>
                    <p class="description">If checked, all custom roles and access restrictions will be permanently deleted when you uninstall the plugin. Default is unchecked (data is preserved).</p>
                </div>

                <p class="submit">
                    <input type="submit" name="arm_save_general" class="button button-primary" value="Save Settings">
                </p>
            </form>
        </div>
        <?php
    }

    private function render_import_export_tab()
    {
        // Handle Import
        if (isset($_POST['arm_import_settings']) && check_admin_referer('arm_import_nonce')) {
            if (!empty($_FILES['import_file']['tmp_name']) && file_exists($_FILES['import_file']['tmp_name'])) {
                $content = file_get_contents($_FILES['import_file']['tmp_name']);
                $data = json_decode($content, true);

                if ($data && isset($data['roles']) && isset($data['restrictions'])) {
                    // 1. Import Roles
                    $imported_roles = $data['roles'];
                    $current_roles = get_option('wp_user_roles');
                    
                    foreach ($imported_roles as $slug => $role_data) {
                        // Create or update role
                        if (!isset($current_roles[$slug])) {
                            add_role($slug, $role_data['name'], $role_data['capabilities']);
                        } else {
                            // Update capabilities if role exists
                            $role_obj = get_role($slug);
                            foreach ($role_data['capabilities'] as $cap => $grant) {
                                if ($grant) {
                                    $role_obj->add_cap($cap);
                                } else {
                                    $role_obj->remove_cap($cap);
                                }
                            }
                        }
                    }

                    // 2. Import Restrictions (Merge Strategy)
                    $imported_restrictions = $data['restrictions'];
                    $current_restrictions = get_option('arm_role_restrictions', []);
                    
                    global $menu, $submenu;
                    // Build a list of valid menu slugs on this site to filter out garbage
                    $valid_slugs = [];
                    foreach ($menu as $item) {
                        if (!empty($item[2])) $valid_slugs[] = $item[2];
                    }
                    // Also submenus
                    foreach ($submenu as $parent => $items) {
                        foreach ($items as $item) {
                            if (!empty($item[2])) $valid_slugs[] = $parent . '|' . $item[2];
                        }
                    }

                    foreach ($imported_restrictions as $role_slug => $hidden_menus) {
                        if (!isset($current_restrictions[$role_slug])) {
                            $current_restrictions[$role_slug] = [];
                        }
                        
                        foreach ($hidden_menus as $menu_slug) {
                            // Only add if it's a valid menu on this site
                            // This handles the requirement: "if new site dont have plugins old exported site has then ignore it"
                            
                            // Check if it's a parent menu or a submenu
                            $is_valid = false;
                            
                            // Direct match (parent or exact submenu slug)
                            if (in_array($menu_slug, $valid_slugs)) {
                                $is_valid = true;
                            } else {
                                // Check if it's a submenu in format parent|child
                                // Sometimes slugs might be slightly different or encoded, but exact match is safest
                                // If it's not in valid_slugs, it means the plugin/page doesn't exist here.
                            }

                            if ($is_valid) {
                                if (!in_array($menu_slug, $current_restrictions[$role_slug])) {
                                    $current_restrictions[$role_slug][] = $menu_slug;
                                }
                            }
                        }
                    }
                    
                    update_option('arm_role_restrictions', $current_restrictions);
                    echo '<div class="notice notice-success"><p>Settings imported successfully.</p></div>';
                    
                } else {
                    echo '<div class="notice notice-error"><p>Invalid JSON file.</p></div>';
                }
            } else {
                echo '<div class="notice notice-error"><p>Please upload a file.</p></div>';
            }
        }
        ?>
        <div class="arm-grid">
            <div class="arm-card">
                <h3>Export Settings</h3>
                <p>Download a JSON file containing all custom roles and access restrictions.</p>
                <form method="post">
                    <?php wp_nonce_field('arm_export_nonce'); ?>
                    <input type="submit" name="arm_export_settings" class="button button-primary" value="Export Settings">
                </form>
            </div>

            <div class="arm-card">
                <h3>Import Settings</h3>
                <p>Upload a JSON file to import settings. Existing restrictions will be merged.</p>
                <form method="post" enctype="multipart/form-data">
                    <?php wp_nonce_field('arm_import_nonce'); ?>
                    <p><input type="file" name="import_file" accept=".json" required></p>
                    <input type="submit" name="arm_import_settings" class="button button-primary" value="Import Settings">
                </form>
            </div>
        </div>
        <?php
    }

    private function render_roles_tab()
    {
        // Handle Form Submission
        if (isset($_POST['arm_create_role']) && check_admin_referer('arm_create_role_nonce')) {
            $name = isset($_POST['role_name']) ? sanitize_text_field(wp_unslash($_POST['role_name'])) : '';
            $slug = isset($_POST['role_slug']) ? sanitize_title(wp_unslash($_POST['role_slug'])) : '';
            $copy = isset($_POST['copy_from']) ? sanitize_text_field(wp_unslash($_POST['copy_from'])) : '';

            if ($name && $slug) {
                $result = $this->roles_manager->create_role($name, $slug, $copy);
                if ($result) {
                    echo '<div class="notice notice-success"><p>Role created successfully.</p></div>';
                } else {
                    echo '<div class="notice notice-error"><p>Role already exists or error occurred.</p></div>';
                }
            }
        }

        if (isset($_POST['arm_delete_role']) && check_admin_referer('arm_delete_role_nonce')) {
            $slug = isset($_POST['role_to_delete']) ? sanitize_text_field(wp_unslash($_POST['role_to_delete'])) : '';
            if ($this->roles_manager->delete_role($slug)) {
                echo '<div class="notice notice-success"><p>Role deleted.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Cannot delete default roles.</p></div>';
            }
        }

        $editable_roles = $this->roles_manager->get_editable_roles();
        global $wp_roles;
        $all_roles = $wp_roles->roles;
        ?>
        <div class="arm-grid">
            <div class="arm-card">
                <h3>Create New Role</h3>
                <form method="post">
                    <?php wp_nonce_field('arm_create_role_nonce'); ?>
                    
                    <div class="arm-form-group">
                        <label for="role_name">Role Name</label>
                        <input type="text" name="role_name" id="role_name" class="arm-input" required placeholder="e.g. Shop Manager">
                    </div>

                    <div class="arm-form-group">
                        <label for="role_slug">Role ID (Slug)</label>
                        <input type="text" name="role_slug" id="role_slug" class="arm-input" required placeholder="e.g. shop_manager">
                    </div>

                    <div class="arm-form-group">
                        <label for="copy_from">Copy Capabilities From</label>
                        <select name="copy_from" id="copy_from" class="arm-input">
                            <option value="">-- None --</option>
                            <?php foreach ($all_roles as $slug => $role): ?>
                                <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($role['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <p class="submit">
                        <input type="submit" name="arm_create_role" class="button button-primary" value="Create Role">
                    </p>
                </form>
            </div>

            <div class="arm-card">
                <h3>Delete Custom Role</h3>
                <p>Select a custom role to delete. Default WordPress roles cannot be deleted.</p>
                <form method="post">
                    <?php wp_nonce_field('arm_delete_role_nonce'); ?>
                    
                    <div class="arm-form-group">
                        <label for="role_to_delete">Select Role</label>
                        <select name="role_to_delete" id="role_to_delete" class="arm-input">
                            <?php foreach ($editable_roles as $slug => $role): ?>
                                <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($role['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <p class="submit">
                        <input type="submit" name="arm_delete_role" class="button button-secondary arm-btn-danger"
                            value="Delete Role" onclick="return confirm('Are you sure? This action cannot be undone.');">
                    </p>
                </form>
            </div>
        </div>
        <?php
    }

    private function render_access_tab()
    {
        // Handle Save
        if (isset($_POST['arm_save_access']) && check_admin_referer('arm_save_access_nonce')) {
            $role_slug = isset($_POST['selected_role']) ? sanitize_text_field(wp_unslash($_POST['selected_role'])) : '';

            // Save Capabilities
            $role_obj = get_role($role_slug);
            if ($role_obj) {
                $posted_caps = isset($_POST['caps']) ? array_map('sanitize_text_field', wp_unslash($_POST['caps'])) : [];
                $admin = get_role('administrator');
                $all_caps = array_keys($admin->capabilities);
                $all_caps = array_unique(array_merge($all_caps, array_keys($role_obj->capabilities)));

                foreach ($all_caps as $cap) {
                    if (in_array($cap, $posted_caps)) {
                        $role_obj->add_cap($cap);
                    } else {
                        $role_obj->remove_cap($cap);
                    }
                }
            }

            // Save Menu Restrictions
            $restrictions = get_option('arm_role_restrictions', []);
            $posted_menus = isset($_POST['hidden_menus']) ? array_map('sanitize_text_field', wp_unslash($_POST['hidden_menus'])) : [];
            $restrictions[$role_slug] = $posted_menus;
            update_option('arm_role_restrictions', $restrictions);

            echo '<div class="notice notice-success"><p>Settings saved for ' . esc_html($role_slug) . '.</p></div>';
        }

        $selected_role = isset($_POST['selected_role']) ? sanitize_text_field(wp_unslash($_POST['selected_role'])) : (isset($_GET['role']) ? sanitize_text_field(wp_unslash($_GET['role'])) : '');
        $editable_roles = $this->roles_manager->get_editable_roles();

        if (!$selected_role && !empty($editable_roles)) {
            $selected_role = array_key_first($editable_roles);
        }

        ?>
        <form method="get">
            <input type="hidden" name="page" value="arm-settings">
            <input type="hidden" name="tab" value="access">
            <div class="arm-card">
                <div class="arm-form-group">
                    <label for="role_selector">Select Role to Manage:</label>
                    <select name="role" id="role_selector" class="arm-input" onchange="this.form.submit()" style="max-width: 300px;">
                        <?php foreach ($editable_roles as $slug => $role): ?>
                            <option value="<?php echo esc_attr($slug); ?>" <?php selected($selected_role, $slug); ?>>
                                <?php echo esc_html($role['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </form>

        <?php if ($selected_role):
            $role_obj = get_role($selected_role);
            $role_caps = $role_obj->capabilities;

            $admin = get_role('administrator');
            $all_caps = array_keys($admin->capabilities);
            $all_caps = array_unique(array_merge($all_caps, array_keys($role_caps)));
            sort($all_caps);

            global $menu, $submenu;
            $restrictions = get_option('arm_role_restrictions', []);
            $current_restrictions = isset($restrictions[$selected_role]) ? $restrictions[$selected_role] : [];
            ?>
            
            <form method="post">
                <?php wp_nonce_field('arm_save_access_nonce'); ?>
                <input type="hidden" name="selected_role" value="<?php echo esc_attr($selected_role); ?>">

                <div class="arm-access-columns">
                    <div class="arm-column">
                        <div class="arm-column-header">
                            <h3>Capabilities</h3>
                            <input type="text" id="cap-search" class="arm-search-box" placeholder="Search capabilities...">
                        </div>
                        <div class="arm-scroll-area" id="caps-list">
                            <?php foreach ($all_caps as $cap): ?>
                                <label class="arm-menu-item">
                                    <input type="checkbox" name="caps[]" value="<?php echo esc_attr($cap); ?>" <?php checked(isset($role_caps[$cap]) && $role_caps[$cap]); ?>>
                                    <span class="cap-name"><?php echo esc_html($cap); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="arm-column">
                        <div class="arm-column-header">
                            <h3>Hide Admin Menus</h3>
                        </div>
                        <div class="arm-scroll-area">
                            <?php
                            foreach ($menu as $item):
                                if (empty($item[0])) continue;
                                $title = wp_strip_all_tags($item[0]);
                                $slug = $item[2];
                                ?>
                                <div class="menu-group">
                                    <label class="arm-menu-item arm-menu-parent">
                                        <input type="checkbox" name="hidden_menus[]" value="<?php echo esc_attr($slug); ?>"
                                            class="parent-menu" data-slug="<?php echo esc_attr($slug); ?>"
                                            <?php checked(in_array($slug, $current_restrictions)); ?>>
                                        <span>
                                            <?php echo esc_html($title); ?>
                                            <small><?php echo esc_html($slug); ?></small>
                                        </span>
                                    </label>

                                    <?php
                                    if (isset($submenu[$slug])) {
                                        echo '<div class="arm-menu-child">';
                                        foreach ($submenu[$slug] as $sub) {
                                            $sub_title = wp_strip_all_tags($sub[0]);
                                            $sub_slug = $sub[2];
                                            $sub_id = $slug . '|' . $sub_slug;
                                            ?>
                                            <label class="arm-menu-item">
                                                <input type="checkbox" name="hidden_menus[]" value="<?php echo esc_attr($sub_id); ?>"
                                                    class="child-menu child-of-<?php echo esc_attr(sanitize_key($slug)); ?>"
                                                    <?php checked(in_array($sub_id, $current_restrictions)); ?>>
                                                <span>
                                                    <?php echo esc_html($sub_title); ?>
                                                    <small><?php echo esc_html($sub_slug); ?></small>
                                                </span>
                                            </label>
                                            <?php
                                        }
                                        echo '</div>';
                                    }
                                    ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <p class="submit" style="margin-top: 20px;">
                    <input type="submit" name="arm_save_access" class="button button-primary" value="Save Changes">
                </p>
            </form>

            <script>
            jQuery(document).ready(function($) {
                // Checkbox Logic
                $('.parent-menu').on('change', function() {
                    var $group = $(this).closest('.menu-group');
                    var $children = $group.find('.child-menu');
                    $children.prop('checked', $(this).is(':checked'));
                });

                $('.child-menu').on('change', function() {
                    if (!$(this).is(':checked')) {
                        var $group = $(this).closest('.menu-group');
                        var $parent = $group.find('.parent-menu');
                        $parent.prop('checked', false);
                    }
                });

                // Capability Search
                $('#cap-search').on('keyup', function() {
                    var value = $(this).val().toLowerCase();
                    $('#caps-list label').filter(function() {
                        $(this).toggle($(this).find('.cap-name').text().toLowerCase().indexOf(value) > -1)
                    });
                });
            });
            </script>
        <?php endif; ?>
    <?php
    }
}
