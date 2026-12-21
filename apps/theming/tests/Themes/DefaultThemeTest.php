<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Theming\Tests\Themes;

use OCA\Theming\AppInfo\Application;
use OCA\Theming\ImageManager;
use OCA\Theming\ITheme;
use OCA\Theming\Service\BackgroundService;
use OCA\Theming\Themes\DefaultTheme;
use OCA\Theming\ThemingDefaults;
use OCA\Theming\Util;
use OCP\App\IAppManager;
use OCP\Files\IAppData;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\ServerVersion;
use PHPUnit\Framework\MockObject\MockObject;

class DefaultThemeTest extends AccessibleThemeTestCase {
	private ThemingDefaults&MockObject $themingDefaults;
	private IUserSession&MockObject $userSession;
	private IURLGenerator&MockObject $urlGenerator;
	private ImageManager&MockObject $imageManager;
	private IConfig&MockObject $config;
	private IL10N&MockObject $l10n;
	private IAppManager&MockObject $appManager;

	protected function setUp(): void {
		$this->themingDefaults = $this->createMock(ThemingDefaults::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->imageManager = $this->createMock(ImageManager::class);
		$this->config = $this->createMock(IConfig::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->appManager = $this->createMock(IAppManager::class);

		$this->util = new Util(
			$this->createMock(ServerVersion::class),
			$this->config,
			$this->appManager,
			$this->createMock(IAppData::class),
			$this->imageManager
		);

		$defaultBackground = BackgroundService::SHIPPED_BACKGROUNDS[BackgroundService::DEFAULT_BACKGROUND_IMAGE];

		$this->themingDefaults
			->expects($this->any())
			->method('getColorPrimary')
			->willReturn($defaultBackground['primary_color']);

		$this->themingDefaults
			->expects($this->any())
			->method('getColorBackground')
			->willReturn($defaultBackground['background_color']);

		$this->themingDefaults
			->expects($this->any())
			->method('getDefaultColorPrimary')
			->willReturn($defaultBackground['primary_color']);

		$this->themingDefaults
			->expects($this->any())
			->method('getDefaultColorBackground')
			->willReturn($defaultBackground['background_color']);

		$this->themingDefaults
			->expects($this->any())
			->method('getBackground')
			->willReturn('/apps/' . Application::APP_ID . '/img/background/' . BackgroundService::DEFAULT_BACKGROUND_IMAGE);

		$this->l10n
			->expects($this->any())
			->method('t')
			->willReturnCallback(function ($text, $parameters = []) {
				return vsprintf($text, $parameters);
			});

		$this->urlGenerator
			->expects($this->any())
			->method('imagePath')
			->willReturnCallback(function ($app = 'core', $filename = '') {
				return "/$app/img/$filename";
			});

		$this->theme = new DefaultTheme(
			$this->util,
			$this->themingDefaults,
			$this->userSession,
			$this->urlGenerator,
			$this->imageManager,
			$this->config,
			$this->l10n,
			$this->appManager,
			null,
		);

		parent::setUp();
	}

	public function testGetId(): void {
		$this->assertEquals('default', $this->theme->getId());
	}

	public function testGetType(): void {
		$this->assertEquals(ITheme::TYPE_THEME, $this->theme->getType());
	}

	public function testGetTitle(): void {
		$this->assertEquals('System default theme', $this->theme->getTitle());
	}

	public function testGetEnableLabel(): void {
		$this->assertEquals('Enable the system default', $this->theme->getEnableLabel());
	}

	public function testGetDescription(): void {
		$this->assertEquals('Using the default system appearance.', $this->theme->getDescription());
	}

	public function testGetMediaQuery(): void {
		$this->assertEquals('', $this->theme->getMediaQuery());
	}

	/**
	 * @param list<string> $markers
	 */
	private function assertInOrder(string $css, array $markers): void {
		$position = -1;
		foreach ($markers as $marker) {
			$found = strpos($css, $marker);
			$this->assertNotFalse($found, 'Missing ' . $marker);
			$this->assertGreaterThan($position, $found, $marker . ' is out of order');
			$position = $found;
		}
	}

	/**
	 * Plain: :root, then the system preference media queries, including the
	 * contrast and color scheme upgrades for pinned appearances.
	 * Only the base :root rule sets the animation durations.
	 */
	public function testPlainStylesheet(): void {
		$css = $this->theme->getStylesheet(true);

		$this->assertInOrder($css, [
			':root {',
			'@media (prefers-color-scheme: light)',
			'@media (prefers-color-scheme: dark) {',
			'@media (prefers-contrast: more)',
			'@media (prefers-color-scheme: dark) and (prefers-contrast: more)',
		]);
		$this->assertMatchesRegularExpression('/^:root \{[^}]*--font-face:/', $css);
		$this->assertMatchesRegularExpression('/^:root \{[^}]*--animation-quick:100ms;[^}]*--animation-slow:200ms;/', $css);
		$this->assertSame(1, substr_count($css, '--animation-quick'));
		$this->assertSame(1, substr_count($css, '--animation-slow'));

		$contrast = $this->mediaQueryBlock($css, '@media (prefers-contrast: more)');
		$dark = $this->mediaQueryBlock($css, '@media (prefers-color-scheme: dark) {');
		$darkContrast = $this->mediaQueryBlock($css, '@media (prefers-color-scheme: dark) and (prefers-contrast: more)');

		$this->assertMatchesRegularExpression('/:root \{[^}]*--color-main-text:#000000;/', $contrast);
		$this->assertMatchesRegularExpression('/:root \{[^}]*--color-main-background:#ffffff;/', $contrast);
		$this->assertDoesNotMatchRegularExpression('/\[data-theme-/', $contrast);

		$this->assertMatchesRegularExpression('/:root \{[^}]*--color-main-background:#171717;/', $dark);
		$this->assertDoesNotMatchRegularExpression('/\[data-theme-/', $dark);

		$this->assertMatchesRegularExpression('/:root \{[^}]*--color-main-text:#ffffff;/', $darkContrast);
		$this->assertMatchesRegularExpression('/:root \{[^}]*--color-main-background:#000000;/', $darkContrast);
		$this->assertDoesNotMatchRegularExpression('/\[data-theme-/', $darkContrast);

		// Pinned light and dark keep their scheme and take the high contrast palette.
		$firstContrastAt = strpos($css, '@media (prefers-contrast: more)');
		$pinnedContrast = $this->mediaQueryBlock($css, '@media (prefers-contrast: more)', $firstContrastAt + 1);
		$this->assertMatchesRegularExpression('/\[data-theme-light\] \{[^}]*--color-main-text:#000000;/', $pinnedContrast);
		$this->assertMatchesRegularExpression('/\[data-theme-light\] \{[^}]*--color-main-background:#ffffff;/', $pinnedContrast);
		$this->assertMatchesRegularExpression('/\[data-theme-dark\] \{[^}]*--color-main-text:#ffffff;/', $pinnedContrast);
		$this->assertMatchesRegularExpression('/\[data-theme-dark\] \{[^}]*--color-main-background:#000000;/', $pinnedContrast);
		$this->assertMatchesRegularExpression('/:root:has\(> body\[data-theme-light\]\) \{[^}]*--color-main-background:#ffffff;/', $pinnedContrast);
		$this->assertMatchesRegularExpression('/:root:has\(> body\[data-theme-dark\]\) \{[^}]*--color-main-background:#000000;/', $pinnedContrast);
		$this->assertStringNotContainsString('[data-theme-light-highcontrast]', $pinnedContrast);
		$this->assertStringNotContainsString('[data-theme-dark-highcontrast]', $pinnedContrast);

		// System appearance with high contrast pinned follows the OS dark scheme.
		$this->assertMatchesRegularExpression('/@media \(prefers-color-scheme: dark\) \{\[data-theme-highcontrast\] \{[^}]*--color-main-background:#000000;/', $css);
	}

	/**
	 * Not plain: only data-theme-* rules for pinned appearances.
	 * None of them set the font face or the animation durations.
	 */
	public function testScopedStylesheet(): void {
		$css = $this->theme->getStylesheet(false);

		$this->assertInOrder($css, [
			'[data-theme-light] {',
			'[data-theme-dark] {',
			'[data-theme-light-highcontrast] {',
			'[data-theme-dark-highcontrast] {',
			'[data-theme-highcontrast] {',
		]);
		$this->assertStringNotContainsString('@media', $css);
		$this->assertDoesNotMatchRegularExpression('/(^|\})\s*:root \{/', $css);
		$this->assertStringNotContainsString('--font-face', $css);
		$this->assertStringNotContainsString('--animation-quick', $css);
		$this->assertStringNotContainsString('--animation-slow', $css);

		$this->assertMatchesRegularExpression('/\[data-theme-light\] \{[^}]*--color-main-text:#222222;/', $css);
		$this->assertStringContainsString(':root:has(> body[data-theme-dark]) { color-scheme:dark; }', $css);
		$this->assertStringContainsString(':root:has(> body[data-theme-light]) { color-scheme:light; }', $css);
	}

	/**
	 * The rule body of one @media block. Nested braces in custom CSS stay inside it.
	 */
	private function mediaQueryBlock(string $css, string $header, int $offset = 0): string {
		$start = strpos($css, $header, $offset);
		$this->assertNotFalse($start, 'Missing ' . $header);
		$open = strpos($css, '{', $start);
		$this->assertNotFalse($open);
		$depth = 0;
		$length = strlen($css);
		for ($i = $open; $i < $length; $i++) {
			if ($css[$i] === '{') {
				$depth++;
			} elseif ($css[$i] === '}') {
				$depth--;
				if ($depth === 0) {
					return substr($css, $open, $i - $open + 1);
				}
			}
		}

		$this->fail('Unclosed ' . $header);
	}

	public function testGetCustomCss(): void {
		$this->assertEquals('', $this->theme->getCustomCss());
	}

	/**
	 * Ensure parity between the default theme and the static generated file
	 * @see ThemingController.php:313
	 */
	public function testThemindDisabledFallbackCss(): void {
		// Generate variables
		$variables = '';
		foreach ($this->theme->getCSSVariables() as $variable => $value) {
			$variables .= "  $variable: $value;" . PHP_EOL;
		};

		$css = "\n:root {" . PHP_EOL . "$variables}" . PHP_EOL;
		$fallbackCss = file_get_contents(__DIR__ . '/../../css/default.css');
		// Remove comments
		$fallbackCss = preg_replace('/\s*\/\*[\s\S]*?\*\//m', '', $fallbackCss);
		// Remove blank lines
		$fallbackCss = preg_replace('/\s*\n\n/', "\n", $fallbackCss);

		$this->assertEquals($css, $fallbackCss);
	}
}
