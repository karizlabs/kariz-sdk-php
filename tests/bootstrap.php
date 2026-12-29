<?php

// Allow the integration command in README (KARIZ_TEST_URL / KARIZ_TEST_KEY).
if (($key = getenv('KARIZ_TEST_KEY')) !== false && $key !== '') {
    putenv('KARIZ_API_KEY=' . $key);
}
if (($url = getenv('KARIZ_TEST_URL')) !== false && $url !== '') {
    putenv('KARIZ_URL=' . $url);
}

$vendor = __DIR__ . '/../vendor/autoload.php';
if (is_file($vendor)) {
    require $vendor;

    return;
}
spl_autoload_register(function (string $class) {
    $file = '/usr/share/php/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
spl_autoload_register(function (string $class) {
    if (str_starts_with($class, 'Grpc\\')) {
        require getenv('GRPC_LIB') . '/' . substr($class, 5) . '.php';

        return;
    }
    $roots = ['Kariz\\Queue\\V1\\' => 'gen/Kariz/Queue/V1/', 'GPBMetadata\\' => 'gen/GPBMetadata/', 'Kariz\\' => 'src/'];
    foreach ($roots as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            require __DIR__ . '/../' . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            return;
        }
    }
});
