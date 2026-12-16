<?php
namespace quotation;

/**
 * Le seuil de publication, tenu à l'envoi du relevé.
 *
 * Ce qui s'y prouve :
 * 1. `CollectLib::countTargets()` compte les fermes rattachées qui contribuent et les réponses
 *    sans compte, réduites au périmètre comme une collecte ouverte le serait ;
 * 2. l'envoi du relevé et le mot ne s'offrent que si les prix figés de la collecte en publient
 *    un.
 *
 * Décor : `CommunityDecorTest`. Ses deux fermes qui contribuent n'ont pas de code postal, donc
 * aucun département, et sa troisième ne contribue pas.
 *
 * Planche « mercuriale-reseaux-seuil »
 *
 * Lancement : dev/test package=quotation file=CollectThreshold
 */
class CollectThresholdTest extends CommunityDecorTest {

	/** Une réponse sans compte dans le Rhône, le seul département que le décor puisse viser. */
	private function seedResponse(): Response {

		$eResponse = new Response([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest seuil réponse',
			'email' => 'zztest.seuil.reponse@example.org',
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		// Sans build() : il vérifierait le pays et le code postal saisis au formulaire public, alors
		// que le décor ne veut qu'une réponse sans compte dans un département connu.
		ResponseLib::create($eResponse);

		return $eResponse;

	}

	/**
	 * Sans build() : il vérifierait le nom saisi à l'écran, que le décor fixe lui-même. Relu par
	 * `getByStructure()`, qui porte les membres que le périmètre lit.
	 */
	private function seedSection(string $name, \user\User $eUser = new \user\User()): \structure\Section {

		$eSection = new \structure\Section(['structure' => $this->eStructureNetwork, 'name' => $name]);

		\structure\SectionLib::create($eSection);

		if($eUser->notEmpty()) {
			\structure\SectionLib::associateUser($eSection, $eUser);
		}

		return \structure\SectionLib::getByStructure($this->eStructureNetwork)[$eSection['id']];

	}

	private function seedClosedCollect(string $name): Collect {

		$eCollect = $this->seedCollect(new \DateTime(\Clock::date())->modify('+1 day')->format('Y-m-d'), TRUE, $name);

		CollectLib::close($eCollect);

		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

	}

	/**
	 * Les prix figés d'une collecte, sur une cotation de base. Forme de `CommunityReportTest::freeze()`.
	 */
	private function freeze(Collect $eCollect, bool $published): void {

		$eQuotation = $this->getQuotationBaseActive();

		$eQuotation['resultPrivate'] = $published ? ['n' => 5, 'price' => 3.0, 'median' => 3.0, 'min' => 2.0, 'max' => 4.0, 'lowest' => 1.0, 'highest' => 6.0] : NULL;
		$eQuotation['resultPro'] = NULL;

		CollectPriceLib::freezeCollect($eCollect, [(string)$eCollect['community']['id'] => [Reference::ALL => new \Collection([$eQuotation['id'] => $eQuotation])]], FALSE);

	}

	/**
	 * 1. Le décompte des fermes visées.
	 */
	public function testCountTargets(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->assertEquals(2, CollectLib::countTargets($this->eStructureNetwork, new \Collection(), []), 'tout le réseau, les deux fermes qui contribuent');

		$this->seedResponse();

		$this->assertEquals(3, CollectLib::countTargets($this->eStructureNetwork, new \Collection(), []), 'une réponse sans compte compte aussi');
		$this->assertEquals(1, CollectLib::countTargets($this->eStructureNetwork, new \Collection(), ['69']), 'un département ne garde que ce qu\'il place, ici la réponse');
		$this->assertEquals(0, CollectLib::countTargets($this->eStructureNetwork, new \Collection(), ['01']), 'un département sans personne ne compte rien');

		$eSectionFarms = $this->seedSection('zzTest seuil sous-groupe', $this->eUserMember);
		$eSectionEmpty = $this->seedSection('zzTest seuil sous-groupe vide');

		$this->assertEquals(2, CollectLib::countTargets($this->eStructureNetwork, new \Collection([$eSectionFarms['id'] => $eSectionFarms]), []), 'un sous-groupe garde ses fermes et écarte la réponse, qui n\'a pas de compte');
		$this->assertEquals(0, CollectLib::countTargets($this->eStructureNetwork, new \Collection([$eSectionEmpty['id'] => $eSectionEmpty]), []), 'un sous-groupe sans membre ne compte rien');
		$this->assertEquals(0, CollectLib::countTargets($this->eStructureNetwork, new \Collection([$eSectionFarms['id'] => $eSectionFarms]), ['69']), 'les deux listes se croisent');

	}

	/**
	 * 2. Les gestes du relevé selon ses prix figés.
	 */
	public function testSendReport(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollectOpen = $this->seedCollect(new \DateTime(\Clock::date())->modify('+1 day')->format('Y-m-d'), TRUE, 'zzTest seuil ouverte');

		$this->assertFalse($eCollectOpen->acceptReport(), 'une collecte ouverte n\'a pas de relevé');

		$eCollectWaiting = $this->seedClosedCollect('zzTest seuil terminée');
		CollectLib::fillPublished($eCollectWaiting);

		$this->assertTrue($eCollectWaiting->acceptReport(), 'terminée, elle a un relevé');
		$this->assertFalse($eCollectWaiting->acceptSendReport(), 'mais rien ne part avant le gel, faute de prix figés');
		$this->assertFalse($eCollectWaiting->acceptWord(), 'ni le mot qui l\'accompagne');

		$eCollectEmpty = $this->seedClosedCollect('zzTest seuil gelée sans prix');

		$this->freeze($eCollectEmpty, FALSE);

		$eCollectEmpty['answered'] = 3;
		CollectLib::fillPublished($eCollectEmpty);

		$this->assertFalse($eCollectEmpty->acceptSendReport(), 'gelé sans prix publié, le relevé ne part pas');

		$eCollectPublished = $this->seedClosedCollect('zzTest seuil gelée avec prix');
		$this->freeze($eCollectPublished, TRUE);
		CollectLib::fillPublished($eCollectPublished);

		$this->assertTrue($eCollectPublished->acceptSendReport(), 'avec un prix figé, le relevé part');
		$this->assertTrue($eCollectPublished->acceptWord(), 'et le mot s\'écrit');

	}

}
?>
