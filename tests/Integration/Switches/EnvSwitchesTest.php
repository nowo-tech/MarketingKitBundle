<?php

declare(strict_types=1);

namespace Nowo\MarketingKitBundle\Tests\Integration\Switches;

use Nowo\MarketingKitBundle\Form\MarketingToolType;
use Nowo\MarketingKitBundle\Provider\CustomScriptRenderer;
use Nowo\MarketingKitBundle\Security\AllowAllMarketingKitAccessChecker;
use Nowo\MarketingKitBundle\Security\ConfigurableMarketingKitAccessChecker;
use Nowo\MarketingKitBundle\Security\MarketingKitAccessCheckerInterface;
use Nowo\MarketingKitBundle\Service\MarketingScriptRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;
use Symfony\Component\Filesystem\Filesystem;

use function assert;

/**
 * Options written as `%env(...)%` on a real kernel (compiled and dumped, debug off): the value counts at run time, or the
 * build says that the option takes a literal.
 */
final class EnvSwitchesTest extends TestCase
{
    private const SWITCH = '%env(bool:NOWO_TEST_SWITCH)%';

    protected function setUp(): void
    {
        (new Filesystem())->remove(SwitchesKernel::root());
    }

    protected function tearDown(): void
    {
        self::setVariable(null);
        (new Filesystem())->remove(SwitchesKernel::root());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null, string}>
     */
    public static function refusals(): iterable
    {
        yield 'variable' => [['security' => ['allow_unauthenticated' => self::SWITCH]], null, 'test'];
        yield 'variable and access_checker' => [['security' => ['allow_unauthenticated' => self::SWITCH, 'access_checker' => 'app.checker']], null, 'test'];
        yield 'variable left by when@<env>' => [[], 'literal_overrides_variable', 'other'];
        yield 'variable set by when@<env>' => [[], 'variable_overrides_literal', 'variable'];
        yield 'parameter that holds a variable' => [[], 'parameter_variable', 'test'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusals')]
    public function testAllowUnauthenticatedRefusesAVariable(array $config, ?string $file, string $environment): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"nowo_marketing_kit.security.allow_unauthenticated" must be a literal true or false');
        $this->container($config, $file, $environment);
    }

    /**
     * @return iterable<string, array{string, string, class-string}>
     */
    public static function literals(): iterable
    {
        yield 'true replaces the variable' => ['literal_overrides_variable', 'on', AllowAllMarketingKitAccessChecker::class];
        yield 'false replaces the variable' => ['literal_overrides_variable', 'off', ConfigurableMarketingKitAccessChecker::class];
        yield 'other environment' => ['variable_overrides_literal', 'other', ConfigurableMarketingKitAccessChecker::class];
        yield 'parameter that holds false' => ['parameter_literal', 'test', ConfigurableMarketingKitAccessChecker::class];
        yield 'parameter that holds true' => ['parameter_literal', 'on', AllowAllMarketingKitAccessChecker::class];
    }

    /**
     * @param class-string $checker
     */
    #[DataProvider('literals')]
    public function testALiteralChoosesTheAccessChecker(string $file, string $environment, string $checker): void
    {
        self::assertInstanceOf($checker, $this->container([], $file, $environment)->get(MarketingKitAccessCheckerInterface::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string, string}>
     */
    public static function switches(): iterable
    {
        yield 'security.allow_custom_html in CustomScriptRenderer' => [['security' => ['allow_custom_html' => self::SWITCH]], CustomScriptRenderer::class, 'allowCustomHtml'];
        yield 'security.allow_custom_html in MarketingToolType' => [['security' => ['allow_custom_html' => self::SWITCH]], MarketingToolType::class, 'allowCustomHtml'];
        yield 'security.allow_required_trackers in MarketingScriptRenderer' => [['security' => ['allow_required_trackers' => self::SWITCH]], MarketingScriptRenderer::class, 'allowRequiredTrackers'];
        yield 'security.allow_required_trackers in MarketingToolType' => [['security' => ['allow_required_trackers' => self::SWITCH]], MarketingToolType::class, 'allowRequiredTrackers'];
    }

    /**
     * @param array<string, mixed> $config
     * @param class-string $service
     */
    #[DataProvider('switches')]
    public function testASwitchFollowsTheVariable(array $config, string $service, string $property): void
    {
        self::setVariable('0');
        self::assertFalse($this->property($config, $service, $property));
        self::setVariable('1');
        self::assertTrue($this->property($config, $service, $property), 'same container');
        self::setVariable('yess');
        self::assertFalse($this->property($config, $service, $property), 'text that is not a boolean');
        self::setVariable(null);
        $this->expectException(EnvNotFoundException::class);
        $this->property($config, $service, $property);
    }

    /**
     * @param array<string, mixed> $config
     * @param class-string $service
     */
    private function property(array $config, string $service, string $property): mixed
    {
        return (new ReflectionProperty($service, $property))->getValue($this->container($config)->get($service));
    }

    /**
     * Services of a fresh kernel. The container is built once per test, then read from its dump.
     *
     * @param array<string, mixed> $config
     */
    private function container(array $config, ?string $file = null, string $environment = 'test'): ContainerInterface
    {
        $kernel = new SwitchesKernel($config, $file, $environment);
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        assert($container instanceof ContainerInterface);

        return $container;
    }

    private static function setVariable(?string $value): void
    {
        $_ENV['NOWO_TEST_SWITCH'] = $value; // @phpstan-ignore frankenphp.worker.noEnvMutation
    }
}
