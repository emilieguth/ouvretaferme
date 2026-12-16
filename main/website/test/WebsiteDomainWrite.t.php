<?php
namespace website;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * L'annuaire (`reference\WebsiteDomain`) porte seul l'adresse, le domaine et l'état d'un site, et le site se lit à
 * travers lui. Il sert l'entrée publique des sites : une écriture qui n'y arriverait pas rendrait un site
 * introuvable, ou le servirait sous une adresse qu'il n'a plus. Chaque cas se joue dans la transaction que `TransactionTest` annule.
 *
 * Décor : le site de F1, monté sous F1 ouverte comme la page du site l'ouvre, et celui de F2 sous F2 quand un cas a
 * besoin d'une autre structure. Aucune des deux n'a de site dans le décor ; un site pris dans la dev serait celui d'une
 * structure dont la base peut manquer, et `WebsiteLib::getByStructure()` l'ouvrirait.
 *
 * Lancement : dev/test package=website file=WebsiteDomainWrite
 */
class WebsiteDomainWriteTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new \structure\StructureModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure(\structure\StructureLib::getById(\structure\FixtureLib::F1));

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\Structure::resetConnected();

	}

	/**
	 * Les domaines de la production, le temps d'un cas : ceux que le refus lit sont ceux de l'installation.
	 */
	private function asProduction(\Closure $closure): void {

		$url = \Lime::getUrl();
		$hosts = \Lime::getSessionHosts();

		try {

			\Lime::setUrls([LIME_ENV => 'https://www.ouvretaferme.org']);
			\Lime::setSessionHosts([LIME_ENV => ['www.circuitscourts.fr']]);

			$closure();

		} finally {
			\Lime::setUrls([LIME_ENV => $url]);
			\Lime::setSessionHosts([LIME_ENV => $hosts]);
		}

	}

	/**
	 * Le refus du domaine posté, sous le `build()` de la page du site, ou NULL s'il est accepté.
	 */
	private function getDomainRefusal(\reference\WebsiteDomain $eWebsiteDomain, string $domain, string $for = 'update'): ?string {

		$fw = new \FailWatch();

		$eWebsiteDomain->build(['domain'], ['domain' => $domain], new \PropertyList($for));

		foreach(['check', 'format', 'reserved', 'prefix'] as $step) {
			if($fw->has('WebsiteDomain::domain.'.$step)) {
				return $step;
			}
		}

		return NULL;

	}

	/**
	 * Les structures du décor que le cas monte n'ont pas déjà un site, lu chacun sous sa structure.
	 */
	private function assertWithoutWebsite(int ...$structures): bool {

		foreach($structures as $structure) {

			$eWebsiteDomain = $this->asConnected(new \structure\Structure(['id' => $structure]), fn() => \reference\WebsiteDomainLib::getByStructure(new \structure\Structure(['id' => $structure])));

			if($this->assertDecorPresent($eWebsiteDomain->empty(), 'la structure '.$structure.' du décor sans site') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Le site d'une structure du décor, créé comme « Créer le site » le crée, sous la structure ouverte.
	 */
	private function createWebsite(string $internalDomain): Website {

		$eStructure = \structure\Structure::getConnected();

		$eWebsite = new Website([
			'structure' => $eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => $internalDomain]);
		$eWebsite->build(WebsiteLib::getPropertiesCreate(), [
			'name' => 'zzTest site'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('site refusé : '.json_encode($fw->get())));

		WebsiteLib::create($eWebsite);

		return WebsiteLib::getByStructure($eStructure);

	}

	private function getWebsite(): Website {
		return $this->createWebsite('zztest-annuaire-f1');
	}

	/**
	 * Le site de F2, monté et relu sous F2, la connexion rendue à F1.
	 */
	private function getWebsiteOther(): Website {
		return $this->inStructure(\structure\StructureLib::getById(\structure\FixtureLib::F2), fn() => $this->createWebsite('zztest-annuaire-f2'));
	}

	public function testUpdateReachesTheDirectory(): void {

		if($this->assertWithoutWebsite(\structure\FixtureLib::F1) === FALSE) {
			return;
		}

		$eWebsite = $this->getWebsite();

		// Sans `build()` : le test pèse la propagation, le format du domaine a ses propres étapes.
		$eWebsite['eWebsiteDomain']['domain'] = 'zztest-annuaire.example.org';
		WebsiteLib::update($eWebsite, ['domain']);

		$eWebsiteRead = WebsiteLib::getByStructure($eWebsite['structure']);

		$this->assertEquals('zztest-annuaire.example.org', $eWebsiteRead['eWebsiteDomain']['domain'], 'le domaine arrive à l\'annuaire');
		$this->assertEquals(\reference\WebsiteDomain::PENDING, $eWebsiteRead['eWebsiteDomain']['domainStatus'], 'un domaine neuf attend sa configuration');
		$this->assertEquals($eWebsite['id'], \reference\WebsiteDomainLib::getByDomain('zztest-annuaire.example.org')['id'], 'le site se retrouve par son domaine');

		$eWebsite['eWebsiteDomain']['status'] = \reference\WebsiteDomain::INACTIVE;
		WebsiteLib::update($eWebsite, ['status']);
		$this->assertEquals(\reference\WebsiteDomain::INACTIVE, WebsiteLib::getByStructure($eWebsite['structure'])['eWebsiteDomain']['status'], 'le statut aussi');

		$eWebsite['eWebsiteDomain']['oldInternalDomain'] = $eWebsite['eWebsiteDomain']['internalDomain'];
		$eWebsite['eWebsiteDomain']['internalDomain'] = 'zztest-annuaire';
		WebsiteLib::update($eWebsite, ['internalDomain']);
		$this->assertEquals($eWebsite['id'], \reference\WebsiteDomainLib::getByInternalDomain('zztest-annuaire')['id'], 'le site se retrouve par son adresse interne');


	}

	/**
	 * Le site d'une structure ne prend aucun nom des domaines de Ouvretaferme, à la création comme au changement. La
	 * comparaison s'arrête au point : un nom qui finit par les mêmes lettres reste à qui l'a acheté.
	 */
	public function testReservedDomainIsRefused(): void {

		$this->asProduction(function() {

			$domains = [
				'communaute.ouvretaferme.org' => 'reserved',
				'www.ouvretaferme.org' => 'reserved',
				'un.autre.ouvretaferme.org' => 'reserved',
				'ouvretaferme.org' => 'reserved',
				'www.circuitscourts.fr' => 'reserved',
				'circuitscourts.fr' => 'reserved',
				" www.ouvretaferme.org\n" => 'reserved',
				'WWW.Ouvretaferme.ORG' => 'format',
				'www.ouvretaferme.org.' => 'format',
				'www. ouvretaferme.org' => 'format',
				'' => NULL,
				'www.monouvretaferme.org' => NULL,
				'www.mon-ouvretaferme.org' => NULL,
				'ouvretaferme.org.example.org' => NULL,
				'www.ouvretaferme.example.org' => NULL,
			];

			foreach(WebsiteSetting::DOMAINS_RESERVED as $domainReserved) {
				$domains[$domainReserved] = 'reserved';
				$domains['www.'.$domainReserved] = 'reserved';
				$domains['www.mon'.$domainReserved] = NULL;
			}

			foreach($domains as $domain => $refusal) {
				$this->assertEquals($refusal, $this->getDomainRefusal(new \reference\WebsiteDomain(['domain' => NULL]), $domain), 'au changement : '.json_encode($domain));
				$this->assertEquals($refusal, $this->getDomainRefusal(new \reference\WebsiteDomain(), $domain, 'create'), 'à la création : '.json_encode($domain));
			}

		});

		$this->assertEquals('reserved', $this->getDomainRefusal(new \reference\WebsiteDomain(['domain' => NULL]), 'communaute.'.\Lime::getDomain()), 'les domaines de l\'installation qui tourne');

	}

	/**
	 * Un site qui tient déjà un de ces noms le garde tant qu'il ne le change pas, la page du site renvoyant le domaine à
	 * chaque enregistrement. Ni un autre de ces noms, ni le même pour une autre structure.
	 */
	public function testReservedDomainIsKeptByItsWebsite(): void {

		if($this->assertWithoutWebsite(\structure\FixtureLib::F1, \structure\FixtureLib::F2) === FALSE) {
			return;
		}

		$eWebsite = $this->getWebsite();
		$eWebsiteDomainOther = $this->getWebsiteOther()['eWebsiteDomain'];

		// Sans `build()`, qui refuse ce nom : c'est l'état des sites que Ouvretaferme tient sous son domaine.
		\reference\WebsiteDomain::model()->update($eWebsite['eWebsiteDomain'], [
			'domain' => 'zztest.ouvretaferme.org',
			'domainStatus' => \reference\WebsiteDomain::PINGED_SECURED
		]);

		$this->asProduction(function() use($eWebsite, $eWebsiteDomainOther) {

			$eWebsiteRead = WebsiteLib::getByStructure($eWebsite['structure']);

			$this->assertEquals(NULL, $this->getDomainRefusal($eWebsiteRead['eWebsiteDomain'], 'zztest.ouvretaferme.org'), 'le nom déjà tenu et inchangé passe');

			WebsiteLib::update($eWebsiteRead, ['domain']);

			$eWebsiteRead = WebsiteLib::getByStructure($eWebsite['structure']);

			$this->assertEquals(\reference\WebsiteDomain::PINGED_SECURED, $eWebsiteRead['eWebsiteDomain']['domainStatus'], 'et son état ne repart pas en attente');

			$this->assertEquals('reserved', $this->getDomainRefusal($eWebsiteRead['eWebsiteDomain'], 'www.ouvretaferme.org'), 'un nom réservé ne se change pas pour un autre');
			$this->assertEquals('zztest.ouvretaferme.org', $eWebsiteRead['eWebsiteDomain']['domain'], 'le refus laisse le domaine lu en base');

			$this->assertEquals('reserved', $this->getDomainRefusal($eWebsiteDomainOther, 'zztest.ouvretaferme.org'), 'une autre structure ne reprend pas ce nom');

			$this->assertEquals(NULL, $this->getDomainRefusal($eWebsiteRead['eWebsiteDomain'], 'www.example.org'), 'le site peut quitter son nom réservé');

			WebsiteLib::update($eWebsiteRead, ['domain']);

			$this->assertEquals('reserved', $this->getDomainRefusal(WebsiteLib::getByStructure($eWebsite['structure'])['eWebsiteDomain'], 'zztest.ouvretaferme.org'), 'et ne le reprend plus ensuite');

		});

	}

	/**
	 * Le site et l'annuaire s'écrivent ensemble : l'adresse déjà prise d'une autre structure n'en écrit aucun des deux,
	 * et le refus nomme le champ. La même connexion les porte, malgré leurs deux bases.
	 *
	 * Le refus annule la transaction du produit, qui n'a pas de point de reprise (`rollBack()` de `WebsiteLib::update()`) :
	 * il emporte aussi les deux sites que le cas vient de monter. Ce qui se vérifie après lui, c'est qu'aucune des deux
	 * écritures refusées ne reste, ni le nom dans la base de F1, ni l'adresse prise dans l'annuaire de F1.
	 */
	public function testDuplicateAddressWritesNothing(): void {

		if($this->assertWithoutWebsite(\structure\FixtureLib::F1, \structure\FixtureLib::F2) === FALSE) {
			return;
		}

		$eWebsite = $this->getWebsite();
		$eWebsiteOther = $this->getWebsiteOther();

		$internalDomainTaken = $eWebsiteOther['eWebsiteDomain']['internalDomain'];

		$fw = new \FailWatch();

		// Sans `build()` : l'étape du nom réservé refuserait avant l'index, et c'est l'index que ce cas éprouve.
		$eWebsite['name'] = 'zzTest refusé';
		$eWebsite['eWebsiteDomain']['oldInternalDomain'] = $eWebsite['eWebsiteDomain']['internalDomain'];
		$eWebsite['eWebsiteDomain']['internalDomain'] = $internalDomainTaken;

		WebsiteLib::update($eWebsite, ['internalDomain', 'name']);

		$this->assertTrue($fw->has('WebsiteDomain::internalDomain.duplicate'), 'le refus nomme le champ de l\'annuaire');

		$this->assertFalse(Website::model()->whereStructure($eWebsite['structure'])->whereName('zzTest refusé')->exists(), 'le nom refusé ne s\'écrit pas dans le site');
		$this->assertFalse(\reference\WebsiteDomain::model()->whereStructure($eWebsite['structure'])->whereInternalDomain($internalDomainTaken)->exists(), 'ni l\'adresse prise dans l\'annuaire');

	}

	public function testDeleteThenCreateKeepsOneNumber(): void {

		if($this->assertWithoutWebsite(\structure\FixtureLib::F1) === FALSE) {
			return;
		}

		$eWebsite = $this->getWebsite();

		WebsiteLib::delete($eWebsite);

		$this->assertTrue(\reference\WebsiteDomainLib::getByStructure($eWebsite['structure'])->empty(), 'la suppression retire la ligne d\'annuaire');

		// Sans `build()` : l'adresse est celle du test, le format de l'adresse a ses propres étapes.
		$eWebsiteNew = new Website([
			'structure' => $eWebsite['structure'],
			'name' => 'Site du test',
			'eWebsiteDomain' => new \reference\WebsiteDomain(['internalDomain' => 'zztest-annuaire'])
		]);

		WebsiteLib::create($eWebsiteNew);

		$eWebsiteRead = WebsiteLib::getByStructure($eWebsite['structure']);

		$this->assertEquals($eWebsiteRead['id'], $eWebsiteRead['eWebsiteDomain']['id'], 'la création écrit l\'annuaire, sous le même numéro');
		$this->assertEquals('zztest-annuaire', $eWebsiteRead['eWebsiteDomain']['internalDomain'], 'avec son adresse');


	}

	/**
	 * Le ping des domaines sécurisés balaie l'annuaire de tout le parc, puis écrit chaque domaine sous sa structure :
	 * le domaine de F2 y passe comme celui de F1, ouverte.
	 */
	public function testPingFailureCountsOnTheDirectory(): void {

		if($this->assertWithoutWebsite(\structure\FixtureLib::F1, \structure\FixtureLib::F2) === FALSE) {
			return;
		}

		$eWebsiteDomain = $this->getWebsite()['eWebsiteDomain'];
		$eWebsiteDomainOther = $this->getWebsiteOther()['eWebsiteDomain'];

		// Sans `build()` ni Lib : `.invalid` ne se résout jamais, le ping échoue sans sortir de la machine, et
		// l'état posé s'annule avec la transaction.
		\reference\WebsiteDomain::model()->update($eWebsiteDomain, [
			'domain' => 'zztest.invalid',
			'domainStatus' => \reference\WebsiteDomain::FAILURE_SECURED,
			'domainTry' => 0
		]);

		$this->asConnected(\structure\StructureLib::getById(\structure\FixtureLib::F2), fn() => \reference\WebsiteDomain::model()->update($eWebsiteDomainOther, [
			'domain' => 'zztest-f2.invalid',
			'domainStatus' => \reference\WebsiteDomain::CONFIGURED_SECURED,
			'domainTry' => 0
		]));

		DomainLib::buildPingSecure();

		$eWebsiteDomainAfter = \reference\WebsiteDomainLib::getByStructure($eWebsiteDomain['structure']);

		$this->assertEquals(1, $eWebsiteDomainAfter['domainTry'], 'l\'annuaire compte l\'essai');
		$this->assertEquals(\reference\WebsiteDomain::FAILURE_SECURED, $eWebsiteDomainAfter['domainStatus'], 'et garde l\'état');

		$eWebsiteDomainOtherAfter = $this->asConnected(\structure\StructureLib::getById(\structure\FixtureLib::F2), fn() => \reference\WebsiteDomainLib::getByStructure($eWebsiteDomainOther['structure']));

		$this->assertEquals(1, $eWebsiteDomainOtherAfter['domainTry'], 'le domaine d\'une autre structure compte aussi son essai');
		$this->assertEquals(\reference\WebsiteDomain::FAILURE_SECURED, $eWebsiteDomainOtherAfter['domainStatus'], 'et passe en échec');

		$content = new \ReflectionMethod(DomainLib::class, 'getRewriteContentByStatus')->invoke(NULL, $eWebsiteDomainAfter);

		$this->assertTrue(str_contains($content, 'server_name dev-zztest.invalid;'), 'le fichier nginx nomme le domaine de l\'annuaire');

	}

}
?>
