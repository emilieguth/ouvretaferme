<?php
namespace asset;

/**
 * Le champ rapide « TVA déduite lors de l'acquisition » ne s'ouvre et ne s'enregistre que sur une fiche en cours
 * (lot L21 de cession-immo). L'écran ne le propose qu'à `acceptUpdateAcquisitionVat()` (`Asset.u.php`), et la
 * route suivait la règle commune du champ rapide, `acceptUpdate()` : un POST forgé changeait la TVA d'une fiche
 * terminée. La description, elle, reste ouverte sur cette même fiche.
 *
 * Les routes sont exécutées pour de vrai (`\Page::execute`), comme dans `account/test/AncillaryRoute.t.php`.
 *
 * Lancement : dev/test package=asset file=QuickAcquisitionVat
 */
class QuickAcquisitionVatTest extends AssetFixtureTest {

	public function testAcquisitionVatOpensOnOngoingAssetOnly(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, ['description' => 'Tracteur test TVA rapide', 'acquisitionVat' => TRUE]);

		$this->assertEquals(\ViewAction::class, $this->executePage('@module/asset/Asset/quick', [
			'id' => $eAsset['id'],
			'property' => 'acquisitionVat',
		]), 'en cours, le champ rapide s\'ouvre');

		$eAsset['status'] = Asset::ENDED;
		AssetLib::update($eAsset, ['status']);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('@module/asset/Asset/quick', [
			'id' => $eAsset['id'],
			'property' => 'acquisitionVat',
		]), 'terminée, le champ rapide ne s\'ouvre plus');

		$this->executePage('@module/asset/Asset/doQuick', [
			'id' => $eAsset['id'],
			'property' => 'acquisitionVat',
			'acquisitionVat' => '0',
		]);

		$this->assertTrue(Asset::model()->whereId($eAsset['id'])->getValue('acquisitionVat'), 'ni ne s\'enregistre par un POST direct');

		$this->assertEquals(\ViewAction::class, $this->executePage('@module/asset/Asset/quick', [
			'id' => $eAsset['id'],
			'property' => 'description',
		]), 'la description reste ouverte');

	}

	private function executePage(string $path, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		// StructureLib::load() lit REQUEST('structure'), et le champ rapide lit POST('id') et POST('property')
		$input = array_map(strval(...), $input);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		[$_GET, $_POST] = [[], $input];
		$_REQUEST = $input + ['structure' => (string)static::STRUCTURE];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
