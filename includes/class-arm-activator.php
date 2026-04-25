<?php

class ARM_Activator
{
    public static function activate()
    {
        // Set default option for data deletion if not exists
        if (get_option('arm_delete_data_on_uninstall') === false) {
            update_option('arm_delete_data_on_uninstall', 0);
        }
    }
}
