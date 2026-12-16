<?php
namespace thirdParty;

/**
 * Le rattachement d'un client au tiers qui le représente, `selling\CustomerLib::associateThirdParty()`.
 *
 * Le cas qui l'a fait écrire (21/09/2026) : une société remplacée par une autre. Le
 * client avait gardé son compte dans le produit, son SIRET y avait été mis à jour, mais son tiers
 * pointait toujours sur l'ancienne société. La synchro d'une facture électronique résolvait alors le
 * nouveau tiers depuis le flux, `SuperpdpBuilderLib::findThirdParty()` écartant l'ancien pour
 * identité contradictoire, et le rattachement le refusait : « Customer #27415 is already linked to
 * ThirdParty #3, ignoring link to #8 », rejoué à chaque affichage de la page des factures.
 *
 * Deux fonctions lisaient la même contradiction et en tiraient des conclusions opposées. Le
 * rattachement suit désormais l'identité, et refuse tout le reste : ce qui sépare le changement de
 * société de la confusion de deux entités, c'est que le tiers proposé porte le SIREN du client.
 *
 * Lancement : dev/test package=thirdParty file=CustomerThirdPartyReplacement
 */
class CustomerThirdPartyReplacementTest extends \account\AccountingTest {

	const SIRET = '00000006700017';
	const SIREN = '000000067';
	const SIREN_OTHER = '000000075';

	/** Le cas réel : le tiers proposé porte le SIREN du client, l'ancien en porte un autre. */
	public function testReplacesOnMatchingSiren(): void {

		$eThirdPartyOld = $this->createThirdParty(['siren' => self::SIREN_OTHER]);
		$eThirdPartyNew = $this->createThirdParty(['siren' => self::SIREN]);

		$eCustomer = $this->createCustomer(self::SIRET, $eThirdPartyOld);

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdPartyNew);

		$this->assertEquals($eThirdPartyNew['id'], $this->getLinkedThirdPartyId($eCustomer), 'le rattachement suit l\'identité du client');
		$this->assertEquals($eThirdPartyNew['id'], $eCustomer['thirdParty']['id'], 'et l\'élément de l\'appelant porte le nouveau tiers');

	}

	/**
	 * Le rattachement porte déjà le SIREN du client : un document émis du temps de l'autre société ne
	 * le ramène pas en arrière, et n'a rien à signaler — c'est le sens même du remplacement.
	 */
	public function testKeepsOnHistoricalThirdParty(): void {

		$eThirdPartyLinked = $this->createThirdParty(['siren' => self::SIREN]);
		$eThirdPartyOld = $this->createThirdParty(['siren' => self::SIREN_OTHER]);

		$eCustomer = $this->createCustomer(self::SIRET, $eThirdPartyLinked);

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdPartyOld);

		$this->assertEquals($eThirdPartyLinked['id'], $this->getLinkedThirdPartyId($eCustomer), 'le tiers de l\'ancienne société ne reprend pas la main');

	}

	/** Un tiers qui ne porte pas le SIREN du client ne prend la place de personne. */
	public function testKeepsOnForeignSiren(): void {

		$eThirdPartyLinked = $this->createThirdParty(['siren' => self::SIREN_OTHER]);
		$eThirdPartyForeign = $this->createThirdParty(['siren' => '751234561']);

		$eCustomer = $this->createCustomer(self::SIRET, $eThirdPartyLinked);

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdPartyForeign);

		$this->assertEquals($eThirdPartyLinked['id'], $this->getLinkedThirdPartyId($eCustomer), 'deux entités confondues se tranchent à la main, le rattachement ne bouge pas');

	}

	/** Sans identité sur le tiers rattaché, rien ne prouve la contradiction : on ne touche à rien. */
	public function testKeepsWhenLinkedHasNoSiren(): void {

		$eThirdPartyLinked = $this->createThirdParty([]);
		$eThirdPartyNew = $this->createThirdParty(['siren' => self::SIREN]);

		$eCustomer = $this->createCustomer(self::SIRET, $eThirdPartyLinked);

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdPartyNew);

		$this->assertEquals($eThirdPartyLinked['id'], $this->getLinkedThirdPartyId($eCustomer), 'un tiers sans identifiant ne se fait pas chasser');

	}

	/** Sans SIRET sur le client, la comparaison n'a pas lieu : un SIRET mal saisi ne doit pas détacher. */
	public function testKeepsWhenCustomerHasNoSiret(): void {

		$eThirdPartyLinked = $this->createThirdParty(['siren' => self::SIREN_OTHER]);
		$eThirdPartyNew = $this->createThirdParty(['siren' => self::SIREN]);

		$eCustomer = $this->createCustomer(NULL, $eThirdPartyLinked);

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdPartyNew);

		$this->assertEquals($eThirdPartyLinked['id'], $this->getLinkedThirdPartyId($eCustomer), 'un client sans SIRET garde son rattachement');

	}

	/** Le cas courant, inchangé : un client sans tiers prend celui qu'on lui donne. */
	public function testLinksWhenCustomerHasNoThirdParty(): void {

		$eThirdParty = $this->createThirdParty(['siren' => self::SIREN]);

		$eCustomer = $this->createCustomer(self::SIRET, new ThirdParty());

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdParty);

		$this->assertEquals($eThirdParty['id'], $this->getLinkedThirdPartyId($eCustomer), 'le rattachement se pose');

	}

	/** Le SIREN d'un tiers qui ne porte que son SIRET se lit quand même. */
	public function testSirenFallsBackOnSiret(): void {

		$eThirdPartyOld = $this->createThirdParty(['siret' => '00000007500017']);
		$eThirdPartyNew = $this->createThirdParty(['siret' => self::SIRET]);

		$this->assertEquals(self::SIREN_OTHER, $eThirdPartyOld->getSiren(), 'le SIREN se dérive du SIRET');

		$eCustomer = $this->createCustomer(self::SIRET, $eThirdPartyOld);

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdPartyNew);

		$this->assertEquals($eThirdPartyNew['id'], $this->getLinkedThirdPartyId($eCustomer), 'et la comparaison porte dessus');

	}

	private function getLinkedThirdPartyId(\selling\Customer $eCustomer): ?int {

		return \selling\CustomerLib::getById($eCustomer['id'])['thirdParty']['id'] ?? NULL;

	}

	private function createThirdParty(array $values): ThirdParty {

		$name = 'Ai remplacement '.uniqid();

		$eThirdParty = new ThirdParty($values + [
			'name' => $name,
			'legalName' => $name,
		]);

		ThirdPartyLib::create($eThirdParty);

		return ThirdPartyLib::getById($eThirdParty['id']);

	}

	private function createCustomer(?string $siret, ThirdParty $eThirdParty): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRO,
			'destination' => \selling\Customer::INDIVIDUAL,
			'commercialName' => 'Ai remplacement '.uniqid(),
			'email' => 'third-party-replacement-ai-'.uniqid().'@example.org',
			'siret' => $siret,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'thirdParty' => $eThirdParty,
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

}
?>
