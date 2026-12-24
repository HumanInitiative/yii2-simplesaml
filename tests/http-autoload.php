<?php
/**
 * Run: php tests/http-autoload.php
 * No dependencies: Yii, the application's vendor and SimpleSAMLphp are replaced by small stubs.
 */

namespace yii\web {
    class User
    {
        public $enableSession = false;
        public $idParam = '__id';
    }
}

namespace yii\base {
    class InvalidConfigException extends \Exception
    {
    }
}

namespace {
    class Yii
    {
        public static $app;
    }
    Yii::$app = new class {
        public function getSession()
        {
            return new class {
                public function has($key)
                {
                    return false;
                }
            };
        }
    };

    // The application only has these two; anything else must still fall back to SimpleSAMLphp.
    spl_autoload_register(function ($class) {
        $code = [
            'GuzzleHttp\Psr7\Utils' => 'namespace GuzzleHttp\Psr7; class Utils { const FROM = "app"; }',
            'Psr\Http\Message\UriInterface' => 'namespace Psr\Http\Message; interface UriInterface { const FROM = "app"; }',
        ];
        if (isset($code[$class])) {
            eval($code[$class]);
        }
    });

    $ssp = tempnam(sys_get_temp_dir(), 'ssp');
    file_put_contents($ssp, <<<'PHP'
<?php
spl_autoload_register(function ($class) {
    $code = [
        'SimpleSAML\Auth\Simple' => 'namespace SimpleSAML\Auth; class Simple { function __construct($s) {} function getAttributes() { return []; } }',
        'GuzzleHttp\Psr7\Utils' => 'namespace GuzzleHttp\Psr7; class Utils { const FROM = "ssp"; }',
        'GuzzleHttp\Psr7\OnlyInSsp' => 'namespace GuzzleHttp\Psr7; class OnlyInSsp { const FROM = "ssp"; }',
        'Psr\Http\Message\UriInterface' => 'namespace Psr\Http\Message; interface UriInterface { const FROM = "ssp"; }',
        'Psr\Log\LoggerInterface' => 'namespace Psr\Log; interface LoggerInterface { const FROM = "ssp"; }',
    ];
    if (isset($code[$class])) {
        eval($code[$class]);
    }
}, true, true);
PHP
    );

    require __DIR__ . '/../src/WebUser.php';

    // Two instances: the autoloader may only be added once.
    $counts = [];
    foreach ([1, 2] as $i) {
        $user = new pkpudev\simplesaml\WebUser();
        $user->autoloaderPath = $ssp;
        $user->authSource = 'test';
        $user->getSaml();
        $counts[] = count(spl_autoload_functions());
    }
    unlink($ssp);

    $checks = [
        'Guzzle from the application' => GuzzleHttp\Psr7\Utils::FROM === 'app',
        'PSR HTTP from the application' => Psr\Http\Message\UriInterface::FROM === 'app',
        'fallback to SimpleSAMLphp' => GuzzleHttp\Psr7\OnlyInSsp::FROM === 'ssp',
        'other classes untouched' => Psr\Log\LoggerInterface::FROM === 'ssp',
        'registered once' => $counts[0] === $counts[1],
    ];
    foreach ($checks as $name => $ok) {
        echo $ok ? 'ok   ' : 'FAIL ', $name, "\n";
    }
    exit(in_array(false, $checks, true) ? 1 : 0);
}
