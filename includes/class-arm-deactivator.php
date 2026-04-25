<?php

class ARM_Deactivator
{
    public static function deactivate()
    {
        flush_rewrite_rules();
    }
}
