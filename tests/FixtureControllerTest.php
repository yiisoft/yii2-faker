<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\faker;

use PHPUnit\Framework\Attributes\Group;
use yii\base\ActionEvent;
use yii\helpers\FileHelper;
use yiiunit\faker\data\providers\Book;
use yii\faker\FixtureController;
use yii\console\Exception as ConsoleException;

#[Group('console')]
final class FixtureControllerTest extends TestCase
{
    private TestFixtureController $controller;
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $app = $this->mockApplication();
        $this->directory = sys_get_temp_dir() . '/yii-faker-' . bin2hex(random_bytes(8));
        FileHelper::createDirectory($this->directory);
        $this->controller = new TestFixtureController('fixture-faker', $app, [
            'interactive' => false,
            'fixtureDataPath' => $this->directory . '/data',
            'templatePath' => '@yiiunit/faker/data/templates',
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            FileHelper::removeDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function testListsTemplates(): void
    {
        $this->controller->run('templates');
        foreach (['book', 'profile', 'user'] as $name) {
            $this->assertStringContainsString("* $name\n", $this->controller->output);
        }
        $this->assertDirectoryDoesNotExist($this->controller->fixtureDataPath);
    }

    public function testEmptyDirectory(): void
    {
        $this->controller->templatePath = $this->directory;
        foreach (['templates', 'generate-all'] as $action) {
            $this->controller->output = '';
            $this->controller->run($action);
            $this->assertStringContainsString('No fixtures template files', $this->controller->output);
            $this->assertDirectoryDoesNotExist($this->controller->fixtureDataPath);
        }
    }

    public function testDecliningGenerationPreservesExistingFile(): void
    {
        $this->controller->interactive = true;
        FileHelper::createDirectory($this->controller->fixtureDataPath);
        $file = $this->controller->fixtureDataPath . '/user.php';
        file_put_contents($file, 'original');
        $this->assertSame(0, $this->controller->actionGenerate('user'));
        $this->assertStringContainsString('Generate above fixtures?', $this->controller->output);
        $this->assertSame('original', file_get_contents($file));
    }

    public function testCancelledActionSkipsPathCheck(): void
    {
        $this->controller->templatePath = '@missing';
        $this->controller->on(FixtureController::EVENT_BEFORE_ACTION, static function (ActionEvent $event): void {
            $event->isValid = false;
        });
        $this->controller->run('templates');
        $this->assertSame('', $this->controller->output);
    }

    public function testNestedTemplateReceivesIndex(): void
    {
        $this->controller->templatePath = $this->directory . '/templates';
        FileHelper::createDirectory($this->controller->templatePath . '/nested');
        file_put_contents($this->controller->templatePath . '/nested/item.php', '<?php return ["id" => $index];');
        $this->assertSame(0, $this->controller->run('generate-all'));
        $this->assertSame([
            'nested/item0' => ['id' => 0],
            'nested/item1' => ['id' => 1],
        ], require $this->controller->fixtureDataPath . '/nested/item.php');
    }

    public function testInvalidTemplateDoesNotWriteFixture(): void
    {
        $this->controller->templatePath = $this->directory;
        file_put_contents($this->directory . '/invalid.php', '<?php return false;');
        $this->expectException(ConsoleException::class);
        $this->expectExceptionMessage('invalid.php" must return an array.');
        try {
            $this->controller->actionGenerate('invalid');
        } finally {
            $this->assertFileDoesNotExist($this->controller->fixtureDataPath . '/invalid.php');
        }
    }

    public function testGenerateOne(): void
    {
        $filename = $this->controller->fixtureDataPath . '/user.php';
        $this->assertFileDoesNotExist($filename, 'file to be generated should not exist before');

        $this->controller->actionGenerate('user');
        $this->assertFileExists($filename, 'fixture template file should be generated');

        $generatedData = require $this->controller->fixtureDataPath . '/user.php';
        $this->assertIsArray($generatedData);
        $this->assertCount(2, $generatedData, 'by default only 2 fixtures should be generated');

        foreach ($generatedData as $fixtureData) {
            $this->assertIsArray($fixtureData);
            $this->assertNotNull($fixtureData['username'], 'generated "username" should not be empty');
            $this->assertNotNull($fixtureData['email'], 'generated "email" should not be empty');
            $this->assertNotNull($fixtureData['auth_key'], 'generated "auth_key" should not be empty');
            $this->assertNotNull($fixtureData['created_at'], 'generated "created_at" should not be empty');
            $this->assertNotNull($fixtureData['updated_at'], 'generated "updated_at" should not be empty');
        }
    }

    public function testGenerateBoth(): void
    {
        $userFilename = $this->controller->fixtureDataPath . '/user.php';
        $this->assertFileDoesNotExist($userFilename, 'file to be generated should not exist before');

        $profileFilename = $this->controller->fixtureDataPath . '/profile.php';
        $this->assertFileDoesNotExist($profileFilename, 'file to be generated should not exist before');

        $this->assertSame(0, $this->controller->run('generate', ['user', 'profile']));
        $this->assertFileExists($userFilename, 'fixture template file should be generated');
        $this->assertFileExists($profileFilename, 'fixture template file should be generated');
    }

    public function testGenerateNotFound(): void
    {
        $fileName = $this->controller->fixtureDataPath . '/not_existing_template.php';
        $this->assertSame(0, $this->controller->actionGenerate('not_existing_template'));
        $this->assertStringContainsString('NOT found', $this->controller->output);
        $this->assertStringContainsString('not_existing_template', $this->controller->output);
        $this->assertFileDoesNotExist($fileName, 'not existing template should not be generated');
    }

    public function testGenerateProvider(): void
    {
        $bookFilename = $this->controller->fixtureDataPath . '/book.php';
        $this->assertFileDoesNotExist($bookFilename, 'file to be generated should not exist before');

        $this->controller->providers[] = Book::class;
        $this->controller->run('generate', ['book']);
        $this->assertFileExists($bookFilename, 'fixture template file should be generated');
    }

    public function testNothingToGenerateException(): void
    {
        $this->expectException(ConsoleException::class);
        $this->expectExceptionMessage('You should specify input fixtures template files');

        $this->controller->actionGenerate();
    }

    public function testWrongTemplatePathException(): void
    {
        $this->expectException(ConsoleException::class);
        $this->expectExceptionMessage('The template path "@not/existing/fixtures/templates/path" does not exist');

        $this->controller->templatePath = '@not/existing/fixtures/templates/path';
        $this->controller->run('generate', ['user']);
    }

    public function testGenerateParticularTimes(): void
    {
        $filename = $this->controller->fixtureDataPath . '/user.php';
        $this->assertFileDoesNotExist($filename, 'file to be generated should not exist before');

        $this->controller->count = 5;
        $this->controller->actionGenerate('user');
        $this->assertFileExists($filename, 'fixture template file should be generated');

        $generatedData = require $this->controller->fixtureDataPath . '/user.php';
        $this->assertIsArray($generatedData);
        $this->assertCount(5, $generatedData, 'exactly 5 fixtures should be generated for the given template');
    }

    public function testGenerateParticularLanguage(): void
    {
        $filename = $this->controller->fixtureDataPath . '/profile.php';
        $this->assertFileDoesNotExist($filename, 'file to be generated should not exist before');

        $this->controller->language = 'ru_RU';
        $this->controller->actionGenerate('profile');
        $this->assertFileExists($filename, 'fixture template file should be generated');

        $generatedData = require $this->controller->fixtureDataPath . '/profile.php';
        $this->assertIsArray($generatedData);
        $this->assertIsArray($generatedData['profile0']);
        $this->assertIsString($generatedData['profile0']['first_name']);
        $this->assertMatchesRegularExpression('/^[а-яё]+$/iu', $generatedData['profile0']['first_name']);
    }

    public function testGenerateAll(): void
    {
        $userFilename = $this->controller->fixtureDataPath . '/user.php';
        $this->assertFileDoesNotExist($userFilename, 'file to be generated should not exist before');

        $profileFilename = $this->controller->fixtureDataPath . '/profile.php';
        $this->assertFileDoesNotExist($profileFilename, 'file to be generated should not exist before');

        $bookFilename = $this->controller->fixtureDataPath . '/book.php';
        $this->assertFileDoesNotExist($bookFilename, 'file to be generated should not exist before');

        $this->controller->providers[] = Book::class;
        $this->controller->run('generate-all');

        $this->assertFileExists($userFilename, 'fixture template file should be generated');
        $this->assertFileExists($profileFilename, 'fixture template file should be generated');
        $this->assertFileExists($bookFilename, 'fixture template file should be generated');
    }
}

final class TestFixtureController extends FixtureController
{
    public string $output = '';

    #[\Override]
    public function stdout($string): int
    {
        $this->output .= $string;
        return strlen($string);
    }

    #[\Override]
    public function confirm($message, $default = false): bool
    {
        if ($this->interactive) {
            $this->stdout($message);
            return false;
        }
        return parent::confirm($message, $default);
    }
}
