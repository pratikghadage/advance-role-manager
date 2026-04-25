<?php

// If uninstall not called from WordPress, then exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$delete_data = get_option('lma_delete_data_on_uninstall');

if ($delete_data) {
    // 1. Delete Plugin Options
    delete_option('lma_role_restrictions');
    delete_option('lma_delete_data_on_uninstall');

    // 2. Delete Custom Roles (Optional, but good for cleanup if requested)
    // We need to know which roles are custom. Since we don't store a list of "our" roles separately
    // (except in code), we might have to rely on a naming convention or just leave them.
    // However, for this implementation, let's stick to deleting options as that's the main data.
    // If we want to be thorough, we could loop through roles and delete those created by us, 
    // but that requires instantiating the plugin classes which might not be safe here.
    // Let's keep it safe: delete options.
}
