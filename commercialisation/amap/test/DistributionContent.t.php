<?php
namespace amap;

/**
 * Le contenu des paniers d'une date, écrit par le producteur qui la tient :
 *
 * 1. le panneau écrit chaque formule, et un champ vidé retire sa ligne ;
 * 2. le panneau s'ouvre sur le contenu de la date d'avant, et vide sans date d'avant ;
 * 3. une formule postée qui n'est pas de la date fait refuser tout le geste, sans rien écrire ;
 * 4. une date que le producteur ne tient pas, ou plus, n'a pas de panneau ;
 * 5. le pli de la date dit le contenu à annoncer, puis annoncé, et ouvre le panneau ;
 * 6. l'adhérent lit le contenu de sa formule à partir du jour d'annonce, tout de suite sans délai ;
 * 7. la feuille le porte dans le bloc du producteur ;
 * 8. le retrait d'une formule emporte ses contenus ;
 * 9. le panneau et la feuille rangent les formules comme le contrat.
 *
 * Décor : `SubscriptionFixtureTest`, dont la saison part à trente jours : toutes ses dates sont à venir.
 *
 * Lancement : dev/test package=amap file=DistributionContent
 */
class DistributionContentTest extends SubscriptionFixtureTest {

	public function testThePanelWritesEachFormulaAndAnEmptyFieldRemovesIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eProductSmall = $this->formula($eContract, 12.0);

		$eContractProduct = $this->contractProduct($eContract, $eProduct);
		$eContractProductSmall = $this->contractProduct($eContract, $eProductSmall);

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
				$eContractProduct['id'] => "1,5 kg de carottes\n1 botte de poireaux",
				$eContractProductSmall['id'] => '1 kg de carottes'
			])),
			'le contenu de deux formules n\'est pas enregistré'
		);

		$this->assertEquals([
			$eContractProduct['id'] => "1,5 kg de carottes\n1 botte de poireaux",
			$eContractProductSmall['id'] => '1 kg de carottes'
		], $this->contents($eDistribution), 'le contenu relu n\'est pas celui qui a été écrit');

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
				$eContractProduct['id'] => '',
				$eContractProductSmall['id'] => '1 kg de carottes, 1 courge'
			])),
			'un champ vidé fait refuser le geste'
		);

		$this->assertEquals([
			$eContractProductSmall['id'] => '1 kg de carottes, 1 courge'
		], $this->contents($eDistribution), 'le champ vidé garde sa ligne, ou la retouche n\'est pas écrite');

	}

	public function testThePanelStartsFromThePreviousDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$body = $this->panel($eProducer, $eDistributionFirst);

		$this->assertFalse(str_contains($body, DistributionContentUi::url($eProducer, $eDistributionFirst, fromPrevious: TRUE)), 'la première date propose de repartir d\'une date qui n\'existe pas');
		$this->assertTrue(str_contains($body, 'name="content['.$eContractProduct['id'].']"></textarea>'), 'sans date d\'avant ni exemple, le champ n\'est pas vide');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistributionFirst, [
			$eContractProduct['id'] => '1,5 kg de carottes'
		]));

		$body = $this->panel($eProducer, $eDistributionSecond);

		$this->assertTrue(str_contains($body, DistributionContentUi::url($eProducer, $eDistributionSecond, fromPrevious: TRUE)), 'la date suivante ne propose pas de repartir de la précédente');
		$this->assertTrue(str_contains($body, '>1,5 kg de carottes</textarea>'), 'le panneau ne part pas du contenu de la date d\'avant');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistributionSecond, [
			$eContractProduct['id'] => '2 kg de carottes'
		]));

		$this->assertTrue(str_contains($this->panel($eProducer, $eDistributionSecond), '>2 kg de carottes</textarea>'), 'le panneau ne s\'ouvre pas sur le contenu de sa date');
		$this->assertTrue(str_contains($this->panel($eProducer, $eDistributionSecond, fromPrevious: TRUE), '>1,5 kg de carottes</textarea>'), '« Repartir du » ne recharge pas le contenu de la date d\'avant');
		$this->assertEquals([$eContractProduct['id'] => '2 kg de carottes'], $this->contents($eDistributionSecond), '« Repartir du » a écrit');

	}

	/**
	 * Le panneau et la feuille rangent les formules comme le contrat les liste, dans l'ordre de leur
	 * ajout : les noms sont choisis pour que leur ordre alphabétique soit l'inverse.
	 */
	public function testTheFormulasFollowTheContractOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eProductMedium = $this->formula($eContract, 18.0);
		$eProductLarge = $this->formula($eContract, 26.0);

		$this->rename($eProduct, 'zzTest Petit panier');
		$this->rename($eProductMedium, 'zzTest Panier moyen');
		$this->rename($eProductLarge, 'zzTest Grand panier');

		$contractProducts = [
			$this->contractProduct($eContract, $eProduct)['id'],
			$this->contractProduct($eContract, $eProductMedium)['id'],
			$this->contractProduct($eContract, $eProductLarge)['id']
		];

		$action = $this->executePageAction('amap/index:content', $this->input($eProducer, $eDistribution, []), 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($contractProducts, $data->eDistribution['cContractProductContent']->getKeys(), 'le panneau ne range pas les formules comme le contrat');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, array_fill_keys($contractProducts, '1 kg de carottes')));

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);
		DistributionContentLib::fillSheet($eDistribution, $cProducer);

		$this->assertEquals(
			$contractProducts,
			$eProducer['cContractProductContent']->getKeys(),
			'la feuille ne range pas les formules comme le contrat'
		);

	}

	public function testAFormulaNotOfTheDateRefusesTheWholeGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		// Un second contrat du même producteur, qui ne commence qu'à la deuxième date : sa formule
		// n'est pas livrée à la première.
		$eContractLater = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 1)), $this->getDeliveryDate($this->nth($cDistribution, 2)));
		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];
		$eProductLater = $this->product(9.0);
		$this->offer($eCatalog, $eProductLater);
		$eContractProductLater = $this->line($eContractLater, $eProductLater, $eCatalog);
		$this->open($eContractLater);

		$this->assertEquals(
			[\FailAction::class, 'DistributionContent::foreign'],
			$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistributionFirst, [
				$eContractProduct['id'] => '1,5 kg de carottes',
				$eContractProductLater['id'] => '1 kg de pommes'
			])),
			'une formule que la date ne livre pas est acceptée'
		);

		$this->assertEquals([], $this->contents($eDistributionFirst), 'le geste refusé a écrit la formule de la date');

		$this->assertTrue(
			$this->executePageAction('amap/index:content', $this->input($eProducer, $this->nth($cDistribution, 1), []), 'GET') instanceof \ViewAction,
			'témoin : la formule du second contrat n\'est pas livrée à la deuxième date'
		);

	}

	public function testADateNotHeldHasNoPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);

		$eDistributionLast = $this->nth($cDistribution, 2);

		$this->assertTrue($this->executePageAction('amap/index:content', $this->input($eProducer, $eDistributionLast, []), 'GET') instanceof \ViewAction, 'témoin : le panneau d\'une date tenue ne s\'ouvre pas');

		$this->hold($eProducer, $cDistribution, $this->nth($cDistribution, 0), $this->nth($cDistribution, 1));

		$this->assertTrue($this->executePageAction('amap/index:content', $this->input($eProducer, $eDistributionLast, []), 'GET') instanceof \NotExistsAction, 'le panneau d\'une date que le producteur ne tient plus s\'ouvre');
		$this->assertTrue(
			$this->executePageAction('amap/index:doContent', $this->input($eProducer, $eDistributionLast, [$eContractProduct['id'] => '1 kg de carottes'])) instanceof \NotExistsAction,
			'le contenu d\'une date que le producteur ne tient plus s\'écrit'
		);
		$this->assertEquals([], $this->contents($eDistributionLast), 'le geste refusé a écrit');

	}

	public function testTheDeckSaysWhatIsLeftToAnnounce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->announceDays($eProducer, 2);

		$announcedAt = new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('-2 days')->format('Y-m-d');

		$this->assertEquals([DistributionContent::TO_ANNOUNCE, $announcedAt], $this->contentState($eProducer, $eDistribution), 'le pli ne dit pas le contenu à annoncer et le jour où il se lit');
		$this->assertTrue(str_contains($this->unfold($eProducer, $eDistribution), DistributionContentUi::url($eProducer, $eDistribution)), 'le pli n\'ouvre pas le panneau du contenu');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
			$eContractProduct['id'] => '1,5 kg de carottes'
		]));

		$this->assertEquals([DistributionContent::WRITTEN, $announcedAt], $this->contentState($eProducer, $eDistribution), 'le pli ne dit pas le contenu écrit avant le jour où il se lit');

		$this->setClock($announcedAt.' 08:00:00');

		$this->assertEquals([DistributionContent::ANNOUNCED, NULL], $this->contentState($eProducer, $eDistribution), 'le pli ne dit pas le contenu annoncé une fois écrit et lu');

	}

	public function testTheMemberReadsTheContentFromTheAnnouncementDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);

		$eDistribution = $this->nth($cDistribution, 0);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
			$eContractProduct['id'] => "1,5 kg de carottes\n1 botte de poireaux"
		]));

		$content = "1,5 kg de carottes\n1 botte de poireaux";

		$this->assertEquals($content, $this->homeContent($eStructureAmap, $eCustomer), 'sans délai d\'annonce, l\'adhérent ne lit pas le contenu écrit');

		$this->announceDays($eProducer, 2);

		$announcedAt = new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('-2 days')->format('Y-m-d');

		$this->setClock(new \DateTimeImmutable($announcedAt)->modify('-1 day')->format('Y-m-d').' 23:00:00');

		$this->assertEquals(NULL, $this->homeContent($eStructureAmap, $eCustomer), 'l\'adhérent lit le contenu avant le jour d\'annonce');

		$this->setClock($announcedAt.' 07:00:00');

		$this->assertEquals($content, $this->homeContent($eStructureAmap, $eCustomer), 'l\'adhérent ne lit pas le contenu le jour d\'annonce');

	}

	public function testTheSheetCarriesTheContentInTheProducerBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$path = 'ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/distributions/'.$eDistribution['id'].'/feuille';

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
			$eContractProduct['id'] => '1,5 kg de carottes'
		]));

		$this->assertEquals('1,5 kg de carottes', $this->sheetContent($path, $eProducer, $eContractProduct), 'la feuille ne porte pas le contenu de la formule');

	}

	/**
	 * Deux contrats du même producteur livrent le même produit ce jour : leurs deux lignes porteraient
	 * le même nom, et la feuille nomme le contrat de chacune. Seule, une formule n'en dit pas plus.
	 */
	public function testTheSheetNamesTheContractWhenTwoContractsShareTheProduct(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$path = 'ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/distributions/'.$eDistribution['id'].'/feuille';

		$eContractSecond = $this->contract($eProducer, $this->getDeliveryDate($eDistribution), $this->getDeliveryDate($this->nth($cDistribution, 2)));
		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];
		$eContractProductSecond = $this->line($eContractSecond, $eProduct, $eCatalog);
		$this->open($eContractSecond);

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
			$eContractProduct['id'] => '1,5 kg de carottes'
		]));

		$this->assertFalse($this->sheetLine($path, $eProducer, $eContractProduct)['sharedProduct'], 'une formule seule à livrer son produit nomme son contrat');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
			$eContractProduct['id'] => '1,5 kg de carottes',
			$eContractProductSecond['id'] => '1 kg de pommes'
		]));

		$cContractProductSheet = $this->sheetData($path)->cProducer[$eProducer['id']]['cContractProductContent'];

		$nameFirst = ContractLib::getByProducerAndId($eProducer, $eContract['id'])['name'];
		$nameSecond = ContractLib::getByProducerAndId($eProducer, $eContractSecond['id'])['name'];

		$eLineFirst = $cContractProductSheet[$eContractProduct['id']];
		$eLineSecond = $cContractProductSheet[$eContractProductSecond['id']];

		$this->assertEquals([TRUE, '1,5 kg de carottes'], [$eLineFirst['sharedProduct'], $eLineFirst['eDistributionContent']['content']], 'la feuille ne nomme pas le contrat du premier contenu');
		$this->assertEquals([TRUE, '1 kg de pommes'], [$eLineSecond['sharedProduct'], $eLineSecond['eDistributionContent']['content']], 'la feuille ne nomme pas le contrat du second contenu');

		$keys = $cContractProductSheet->getKeys();

		$this->assertEquals(\L::getCollator(TRUE)->compare($nameFirst, $nameSecond) < 0, array_search($eContractProduct['id'], $keys) < array_search($eContractProductSecond['id'], $keys), 'les contenus d\'un même produit ne se rangent pas par nom de contrat');

	}

	public function testRemovingAFormulaRemovesItsContents(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eProductSmall = $this->formula($eContract, 12.0);

		$eContractProduct = $this->contractProduct($eContract, $eProduct);
		$eContractProductSmall = $this->contractProduct($eContract, $eProductSmall);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
			$eContractProduct['id'] => '1,5 kg de carottes',
			$eContractProductSmall['id'] => '1 kg de carottes'
		]));

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doDeleteProduct', ['id' => $eContractProductSmall['id']]),
			'témoin : la formule libre ne se retire pas'
		);

		$this->assertEquals([$eContractProduct['id'] => '1,5 kg de carottes'], $this->contents($eDistribution), 'le contenu de la formule retirée est resté');

	}

	private function contractProduct(Contract $eContract, \product\Product $eProduct): ContractProduct {

		return ContractProduct::model()
			->select(['id'])
			->whereContract($eContract)
			->whereProduct($eProduct)
			->get();

	}

	/**
	 * Le nom d'un produit du décor, écrit en direct : `build()` n'aurait à juger qu'un libellé que le
	 * décor choisit, et le préfixe zzTest garde le produit reconnaissable comme donnée de test.
	 */
	private function rename(\product\Product $eProduct, string $name): void {

		$eProduct['name'] = $name.' '.uniqid();

		$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->select(['name'])->update($eProduct));

	}

	private function input(Producer $eProducer, Distribution $eDistribution, array $content): array {

		return [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id'],
			'content' => $content
		];

	}

	/** Les contenus écrits de la date, indexés par formule. */
	private function contents(Distribution $eDistribution): array {

		$cDistributionContent = DistributionContent::model()
			->select(['contractProduct', 'content'])
			->whereDistribution($eDistribution)
			->getCollection();

		$contents = [];

		foreach($cDistributionContent as $eDistributionContent) {
			$contents[$eDistributionContent['contractProduct']['id']] = $eDistributionContent['content'];
		}

		ksort($contents);

		return $contents;

	}

	/**
	 * Le délai d'annonce écrit sur le rattachement. L'écriture est directe : le réglage s'éprouve dans
	 * `ContractSettingsForm.t.php`, et `build()` n'aurait à juger qu'un entier positif que le décor
	 * choisit. Les rattachements sont mémoïsés par processus (`ProducerLib::getMemorizedByProducer()`) : la page
	 * relirait sans cela le délai d'avant.
	 */
	private function announceDays(Producer $eProducer, ?int $days): void {

		$eProducer['contentAnnouncedDays'] = $days;

		Producer::model()->select(['contentAnnouncedDays'])->update($eProducer);

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

	}

	private function panel(Producer $eProducer, Distribution $eDistribution, bool $fromPrevious = FALSE): string {

		$action = $this->executePageAction('amap/index:content', $this->input($eProducer, $eDistribution, []) + ($fromPrevious ? ['from' => 'previous'] : []), 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new DistributionContentUi()->update($data->eProducer, $data->eDistribution, $data->eDistributionHolder)->body;

	}

	/** Le pli que rend la réponse ciblée, sur ce que sa lecture prépare. */
	private function unfold(Producer $eProducer, Distribution $eDistribution): string {

		$action = $this->executePageAction('amap/index:heldDeck', $this->input($eProducer, $eDistribution, []), 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new DistributionUi()->getHeldDeck($data->eProducer, $data->eDistribution);

	}

	/** L'état du contenu de la date et le jour où il se lit, que la lecture du pli prépare. */
	private function contentState(Producer $eProducer, Distribution $eDistribution): array {

		$action = $this->executePageAction('amap/index:heldDeck', $this->input($eProducer, $eDistribution, []), 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return [$data->eDistribution['contentState'], $data->eDistribution['contentReadFrom']];

	}

	/**
	 * Le contenu que la carte de l'adhérent lit pour sa formule, sur ce que la page de l'AMAP prépare,
	 * `NULL` tant qu'il ne se lit pas.
	 */
	private function homeContent(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): ?string {

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);

		$eDistributionContent = SubscriptionDistributionLib::getHome($cSubscription, NULL)['cSubscriptionDistribution']->first()['eDistributionContent'];

		return $eDistributionContent->empty() ? NULL : $eDistributionContent['content'];

	}

	/** Ce que la page de la feuille prépare. */
	private function sheetData(string $path): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$action = $this->executePageAction($path, [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La ligne d'une formule au contenu de la feuille. */
	private function sheetLine(string $path, Producer $eProducer, ContractProduct $eContractProduct): ContractProduct {
		return $this->sheetData($path)->cProducer[$eProducer['id']]['cContractProductContent'][$eContractProduct['id']];
	}

	/** Le contenu d'une formule que la feuille lit, `NULL` sans contenu. */
	private function sheetContent(string $path, Producer $eProducer, ContractProduct $eContractProduct): ?string {

		$eDistributionContent = $this->sheetLine($path, $eProducer, $eContractProduct)['eDistributionContent'];

		return $eDistributionContent->empty() ? NULL : $eDistributionContent['content'];

	}

}
?>
