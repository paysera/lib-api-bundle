<?php

declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\DependencyInjection;

use Paysera\Bundle\ApiBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Yaml\Yaml;

class ConfigurationTest extends TestCase
{
    /**
     * @param array $expected expected parsed configuration
     * @param string $configFilename filename in Fixtures directory for yaml file to load
     *
     * @dataProvider configurationTestCaseProvider
     */
    public function testGetConfigTreeBuilder(array $expected, string $configFilename)
    {
        $this->assertEquals($expected, $this->processForFile($configFilename));
    }

    public function testErrorPathsOfSeveralConfigurationsAreMerged()
    {
        $configuration = (new Processor())->processConfiguration(new Configuration(), [
            ['error_paths' => ['^/a/']],
            ['error_paths' => '^/b/'],
        ]);

        $this->assertSame(['^/a/', '^/b/'], $configuration['error_paths']);
    }

    /**
     * @dataProvider invalidConfigurationTestCaseProvider
     * @param string $configFilename
     */
    public function testInvalidConfiguration(string $configFilename)
    {
        try {
            $this->processForFile($configFilename);
        } catch (InvalidConfigurationException $exception) {
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('Configuration processing should have failed');
    }

    private function processForFile($configFilename)
    {
        $fullConfiguration = Yaml::parse(file_get_contents(__DIR__ . '/Fixtures/' . $configFilename));
        $configuration = new Configuration();
        $processor = new Processor();
        return $processor->processConfiguration($configuration, [$fullConfiguration['paysera_api']]);
    }

    public function configurationTestCaseProvider()
    {
        return [
            'Parses full structure' => [
                [
                    'locales' => ['en', 'lt', 'lv'],
                    'error_trace_id' => true,
                    'error_paths' => ['^/rest/', '^/api/v1/'],
                    'validation' => [
                        'property_path_converter' => 'your_service_id',
                    ],
                    'path_attribute_resolvers' => [
                        'App\Entity\PersistedEntity' => [
                            'field' => 'identifierField',
                        ],
                        'App\Entity\OtherEntity' => [
                            'field' => 'id',
                        ],
                    ],
                    'pagination' => [
                        'total_count_strategy' => 'always',
                        'maximum_offset' => 999,
                        'maximum_limit' => 888,
                        'default_limit' => 777,
                    ],
                ],
                'full.yaml',
            ],
            'Parses empty' => [
                [
                    'locales' => [],
                    'error_trace_id' => false,
                    'error_paths' => [],
                    'validation' => [
                        'property_path_converter' => null,
                    ],
                    'path_attribute_resolvers' => [],
                    'pagination' => [
                        'total_count_strategy' => 'optional',
                        'maximum_offset' => 1000,
                        'maximum_limit' => 1000,
                        'default_limit' => 100,
                    ],
                ],
                'empty.yaml',
            ],
            'Parses a single error path' => [
                [
                    'locales' => [],
                    'error_trace_id' => false,
                    'error_paths' => ['^/api/'],
                    'validation' => [
                        'property_path_converter' => null,
                    ],
                    'path_attribute_resolvers' => [],
                    'pagination' => [
                        'total_count_strategy' => 'optional',
                        'maximum_offset' => 1000,
                        'maximum_limit' => 1000,
                        'default_limit' => 100,
                    ],
                ],
                'single_error_path.yaml',
            ],
            'Parses null error paths as none' => [
                [
                    'locales' => [],
                    'error_trace_id' => false,
                    'error_paths' => [],
                    'validation' => [
                        'property_path_converter' => null,
                    ],
                    'path_attribute_resolvers' => [],
                    'pagination' => [
                        'total_count_strategy' => 'optional',
                        'maximum_offset' => 1000,
                        'maximum_limit' => 1000,
                        'default_limit' => 100,
                    ],
                ],
                'null_error_paths.yaml',
            ],
        ];
    }

    public function invalidConfigurationTestCaseProvider()
    {
        return [
            ['invalid/pagination_no_maximum_limit.yaml'],
            ['invalid/pagination_invalid_strategy.yaml'],
            ['invalid/pagination_default_limit_too_large.yaml'],
            ['invalid/error_paths_invalid_regexp.yaml'],
            ['invalid/error_paths_not_string.yaml'],
            ['invalid/error_paths_empty_pattern.yaml'],
            ['invalid/error_paths_boolean.yaml'],
            ['invalid/error_paths_unbalanced_brace.yaml'],
            ['invalid/error_paths_false.yaml'],
            ['invalid/error_paths_float.yaml'],
            ['invalid/error_paths_null_item.yaml'],
        ];
    }
}
