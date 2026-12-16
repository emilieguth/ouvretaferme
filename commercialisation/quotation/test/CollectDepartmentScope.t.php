<?php
namespace quotation;

/**
 * Les départements que le panneau d'ouverture d'une collecte propose de cocher.
 *
 * Ce qui s'y prouve :
 * 1. un réseau se voit proposer son périmètre d'intervention, et non les départements de ses
 *    destinataires ;
 * 2. un périmètre vide ne propose aucun département, même quand des destinataires en ont un ;
 * 3. une collecte reprise garde un département sorti du périmètre depuis.
 *
 * Décor : `CommunityDecorTest`, dont les fermes n'ont pas d'adresse. Le destinataire situé est une
 * réponse sans compte posée dans la transaction, en Puy-de-Dôme, hors des périmètres éprouvés.
 *
 * Lancement : dev/test package=quotation file=CollectDepartmentScope
 */
class CollectDepartmentScopeTest extends CommunityDecorTest {

	const POSTCODE = '63000';

	public function testPerimeterIsProposed(): void {

		if($this->start(['73', '15']) === FALSE) {
			return;
		}

		$this->assertEquals(['15', '73'], $this->readDepartments(), 'le panneau propose le périmètre du réseau, trié, et non le 63 de son destinataire');

	}

	public function testEmptyPerimeterProposesNothing(): void {

		if($this->start([]) === FALSE) {
			return;
		}

		$this->assertEquals(['63'], CollectLib::getDepartments($this->eStructureNetwork), 'le destinataire du décor est bien en 63');
		$this->assertEquals([], $this->readDepartments(), 'un périmètre vide ne propose aucun département');

	}

	public function testCollectFromKeepsItsDepartments(): void {

		if($this->start(['15']) === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(\Clock::date(), FALSE);
		$eCollect['departments'] = ['63'];
		CollectLib::update($eCollect, ['departments']);

		$this->assertEquals(['15', '63'], $this->readDepartments(['from' => $eCollect['id']]), 'la collecte reprise garde le 63, sorti du périmètre');

	}

	/**
	 * Le périmètre se pose par le Lib, comme le formulaire des réglages l'enregistre, et le
	 * destinataire par celui des réponses.
	 */
	private function start(array $departments): bool {

		if($this->assertSeed() === FALSE) {
			return FALSE;
		}

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCommunity['departments'] = $departments;
		\structure\CommunityLib::update($eCommunity, ['departments']);

		$eCountry = \user\Country::model()->select(['id'])->whereCode('FR')->get();

		// `build()` aurait exigé un nom, une adresse et un code postal valides, ce que ces valeurs
		// sont ; le décor les pose en direct parce qu'il n'a aucun `$_POST` à valider.
		ResponseLib::create(new Response([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest département',
			'email' => 'zztest.departement.reponse@example.org',
			'legalPostcode' => self::POSTCODE,
			'legalCountry' => $eCountry,
			'organic' => Response::YES,
		]));

		return TRUE;

	}

	/**
	 * Le panneau joué par l'administrateur du décor, comme `callRoute()` joue une adresse. Une route
	 * `/package/page:action` n'est pas déclarée, `Page` la résout par son index, d'où `getPages()`
	 * (forme de `selling\ConfigurationTest::callRoute()`).
	 */
	private function readDepartments(array $get = []): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($this->eUserAdmin);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$get = ['id' => $this->eStructureNetwork['id']] + $get;

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, [], $get];

		$data = new \stdClass();
		$action = 'aucune action';

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'quotation/community:openCollect'), $data);
		} catch(\Action $e) {
			$action = get_class($e);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
			$this->forgetMemoization();
		}

		$this->assertEquals(\ViewAction::class, $action, 'le panneau d\'ouverture se rend');

		return $data->departments;

	}

}
?>
