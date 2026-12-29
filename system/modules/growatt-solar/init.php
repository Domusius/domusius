<?php
// system/modules/growatt-solar/init.php

// Ret add_hook til add_action
add_action('main_menu', function ($currentSide) {
    $active = ($currentSide === 'growatt-solar') ? 'active' : '';
    echo '<a class="nav-item ' . $active . '" href="?side=growatt-solar">Growatt Solar</a>';
});

/*
add_hook('main_menu', function ($currentSide) {
    $active = ($currentSide === 'growatt-solar') ? 'active' : '';
    echo '<a class="nav-item ' . $active . '" href="?side=growatt-solar">Growatt Solar</a>';
});
*/