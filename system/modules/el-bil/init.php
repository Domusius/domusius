<?php
// system/modules/el-bil/init.php

// Tilføj menupunktet til Admin-menuen
add_action('admin_menu', function ($currentSide) {
    // Vi tjekker om vi er på den rigtige side for at give knappen 'active' klassen
    $active = ($currentSide === 'el-bil-settings') ? 'active' : '';
    
    // Linket peger på modulet og den settings-fil, vi lige har lavet
    echo '<a class="collapse-item ' . $active . '" href="?side=el-bil-settings">Elbil Opsætning</a>';
});