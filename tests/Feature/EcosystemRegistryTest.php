<?php

// The registry block (config/nexo-ecosystem.php) is identical in the six apps
// except for one adaptation point: the default of `current`, which is this
// tool's own key (nexo-ui README, step 6; nexo-doctor checks it too). The test
// environment pins NEXO_ECOSYSTEM_CURRENT, so the config value alone would not
// notice a copy that kept the template's 'nexotools': an instance without that
// variable would then call itself Nexo Tools in every header and title.

it('defaults `current` to this tool\'s own key, not the template\'s', function () {
    $source = (string) file_get_contents(config_path('nexo-ecosystem.php'));

    expect($source)->toMatch("/'current' => env\\('NEXO_ECOSYSTEM_CURRENT', 'nexoagenda'\\),/");
});
