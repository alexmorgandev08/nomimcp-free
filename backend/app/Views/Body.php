<?php

namespace NomiMCP\Views;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Config;

class Body
{
    public function render()
    {
        echo '<div id="nomimcp-root"></div>';
    }
}
