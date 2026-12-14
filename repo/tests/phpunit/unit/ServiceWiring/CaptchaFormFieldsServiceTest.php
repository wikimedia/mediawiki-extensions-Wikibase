<?php
declare( strict_types = 1 );

namespace Wikibase\Repo\Tests\Unit\ServiceWiring;

use Wikibase\Lib\SettingsArray;
use Wikibase\Repo\Tests\Unit\ServiceWiringTestCase;
use Wikibase\Repo\View\CaptchaFormFieldsService;

/**
 * @coversNothing
 *
 * @group Wikibase
 *
 * @license GPL-2.0-or-later
 */
class CaptchaFormFieldsServiceTest extends ServiceWiringTestCase {

	public function testConstruction(): void {
		$this->mockService( 'WikibaseRepo.Settings',
			new SettingsArray( [ 'tmpEnableHCaptchaIntegration' => false ] ) );
		$this->assertInstanceOf(
			CaptchaFormFieldsService::class,
			$this->getService( 'WikibaseRepo.CaptchaFormFieldsService' )
		);
	}

}
