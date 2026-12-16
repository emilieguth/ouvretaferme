<?php
namespace amap;

/**
 * Les pages de Producteurs et d'Adhérents, que leurs onglets de tête nomment, sur la donnée que la page
 * et la vue posent pour le gabarit, page entière rendue (`renderRoute()`).
 *
 * Ce qui s'y prouve :
 * 1. chaque page des deux menus, toutes fonctionnalités allumées, pose le menu (`nav`) et la page
 *    (`subNav`) sous lesquels `StructureAmapUi::getGroupTabs()` la range, dans un menu `tabbed` :
 *    c'est ce couple qui choisit l'onglet ouvert, et le gabarit en pose les onglets de tête (`mainTabs`) ;
 * 2. sans fonctionnalité, Adhérents n'a que sa liste et pas d'onglets de tête ;
 * 3. sur la liste des producteurs du bureau, le filtre des états (`mainFilter`), dont dépend le
 *    titre de la liste (`producer.v.php`), est vide tant que personne n'est parti, posé dès qu'un
 *    producteur est retiré ;
 * 4. une fiche et l'import des adhérents restent sous leur menu sans être une de ses pages (`subNav`
 *    à `NULL`), donc sans les onglets de tête du menu, le gabarit gardant ceux que la vue pose, et le
 *    côté ferme d'un contrat et d'une souscription reste rangé sous Commercialisation ;
 * 5. dans la barre du bas du téléphone (`AmapTemplate::getBarTabs()`), Producteurs mène à sa liste sans
 *    feuille et reste marqué sur ses quatre pages, quand Adhérents garde la feuille de ses pages.
 *
 * Décor : `SubscriptionFixtureTest`, une saison tenue par un producteur, un contrat ouvert, et Lison,
 * adhérente reliée au compte salarié du décor, qui y a souscrit. `USER` est l'administrateur de
 * l'AMAP. Le tout dans la transaction annulée de chaque méthode.
 *
 * Lancement : dev/test package=amap file=RubricTab
 */
class RubricTabTest extends SubscriptionFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function testEveryPageNamesItsRubricAndItsPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);
		$this->features(['duties', 'membership', 'form']);

		$eStructure = $this->getStructure($this->amap);
		$ui = new \structure\StructureAmapUi();
		$tabs = $ui->getGroupTabs($eStructure, \structure\MenuLib::getAmapGroupMenus($eStructure));

		$expected = [
			'amap-producer' => ['producer', 'contract', 'wallet', 'referent'],
			'amap-customer' => ['customer', 'membershipRequest', 'duty']
		];

		foreach($expected as $menu => $pages) {

			$this->assertTrue(isset($tabs[$menu]['tabbed']), $menu.' ne rend pas ses pages en onglets de tête');
			$this->assertEquals($pages, array_keys($tabs[$menu]['pages']), $menu.' n\'a pas les pages attendues');

			foreach($tabs[$menu]['pages'] as $page => $tabPage) {

				$rendered = $this->renderRoute($tabPage['href'], $data, $template);

				if($this->assertFalse(class_exists($rendered, FALSE), $menu.'/'.$page.' ('.$tabPage['href'].') ne se rend pas : '.(class_exists($rendered, FALSE) ? $rendered : ''))) {
					$this->assertEquals([$menu, $page], [$template->nav, $template->subNav], $menu.'/'.$page.' ne se range pas sous son onglet');
					$this->assertTrue($ui->getGroupPageTabs($ui->getGroupTabs($data->eStructure, $data->amapMenus), $template->nav, $template->subNav) !== '', $menu.'/'.$page.' n\'aurait pas d\'onglets de tête');
					$this->main($template);
					$this->assertTrue($template->mainTabs !== '', $menu.'/'.$page.' ne reçoit pas les onglets de tête de son menu');

					if($menu === 'amap-producer') {

						$tokens = $this->bar($template);

						$this->assertTrue($tokens['amap-producer']['selected'], $menu.'/'.$page.' ne marque pas Producteurs dans la barre du bas');
						$this->assertEquals([], $tokens['amap-producer']['rows'], $menu.'/'.$page.' : Producteurs ouvre une feuille au lieu de mener à sa liste');
						$this->assertEquals($tabs['amap-producer']['pages']['producer']['href'], $tokens['amap-producer']['href'], $menu.'/'.$page.' : Producteurs ne mène pas à la liste');
						$this->assertEquals(array_keys($tabs['amap-customer']['pages']), array_keys($tokens['amap-customer']['rows']), 'témoin : '.$menu.'/'.$page.' ne rend pas la feuille d\'Adhérents');

					}
				}

			}

		}

	}

	public function testCustomersWithoutFeatureHaveNoTabs(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);
		$this->features([]);

		$rendered = $this->renderRoute(\structure\StructureUi::urlAmapCustomers($this->getStructure($this->amap)), $data, $template);

		if($this->assertFalse(class_exists($rendered, FALSE), 'la liste des adhérents ne se rend pas : '.(class_exists($rendered, FALSE) ? $rendered : ''))) {

			$ui = new \structure\StructureAmapUi();
			$tabs = $ui->getGroupTabs($data->eStructure, $data->amapMenus);

			$this->assertEquals(['customer'], array_keys($tabs['amap-customer']['pages']), 'témoin : Adhérents a d\'autres pages que sa liste');
			$this->assertFalse(isset($tabs['amap-customer']['tabbed']), 'Adhérents d\'une seule page rend ses pages en onglets de tête');
			$this->assertEquals('', $ui->getGroupPageTabs($tabs, $template->nav, $template->subNav), 'la liste seule porte des onglets de tête');

		}

	}

	public function testProducerFilterFollowsRetiredProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$url = \structure\StructureUi::urlAmapProducers($eStructure);

		$rendered = $this->renderRoute($url, $data, $template);

		$this->assertFalse(class_exists($rendered, FALSE), 'la liste des producteurs ne se rend pas : '.(class_exists($rendered, FALSE) ? $rendered : ''));
		$this->assertTrue($data->bureau, 'témoin : l\'administrateur n\'ouvre pas la liste du bureau');
		$this->assertEquals(0, $data->counts[Producer::ARCHIVED], 'témoin : le décor a déjà un producteur retiré');
		$this->assertEquals('', $template->mainFilter, 'un filtre est posé alors que personne n\'est parti');

		$eProducer = new Producer([
			'amap' => $eStructure,
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));
		ProducerLib::archive($eProducer);

		$this->forgetSeed();

		$this->renderRoute($url, $data, $template);

		$this->assertEquals(1, $data->counts[Producer::ARCHIVED], 'témoin : le producteur n\'est pas retiré');
		$this->assertTrue($template->mainFilter !== '', 'aucun filtre alors qu\'un producteur est parti');

	}

	public function testSheetsAndImportsAreNoPageOfTheirRubric(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$eCustomer = $this->customer($eStructure, 'Lison', $this->getUser($this->userEmployee));
		$eSubscription = $this->engage($eStructure, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->features(['duties', 'membership', 'form']);

		$eStructure = $this->getStructure($eStructure['id']);
		$eContract = ContractLib::getById($eContract['id']);
		$eSubscription = SubscriptionLib::getById($eSubscription['id']);
		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		$urls = [
			'fiche d\'un adhérent' => [CustomerUi::url($eCustomer), 'amap-customer'],
			'fiche d\'un producteur' => [ProducerUi::urlSheet($eContract['producer']), 'amap-producer'],
			'contrats d\'un producteur' => [ContractUi::url($eStructure, $eContract['producer']), 'amap-producer'],
			'contrat' => [ContractUi::urlContract($eStructure, $eContract), 'amap-producer'],
			'souscription' => [SubscriptionUi::urlCollective($eSubscription), 'amap-producer'],
			'souscription depuis la fiche d\'un adhérent' => [SubscriptionUi::urlCollectiveForCustomer($eSubscription, $eCustomer), 'amap-customer'],
			'import des adhérents' => ['/selling/csv:importCustomers?id='.$eStructure['id'], 'amap-customer']
		];

		$ui = new \structure\StructureAmapUi();

		foreach($urls as $name => [$url, $menu]) {

			$rendered = $this->renderRoute($url, $data, $template);

			if($this->assertFalse(class_exists($rendered, FALSE), $name.' ('.$url.') ne se rend pas : '.(class_exists($rendered, FALSE) ? $rendered : ''))) {
				$this->assertEquals([$menu, NULL], [$template->nav, $template->subNav], $name.' n\'est pas rangé sous son menu sans en être une page');
				$this->assertEquals('', $ui->getGroupPageTabs($ui->getGroupTabs($data->eStructure, $data->amapMenus), $template->nav, $template->subNav ?? ''), $name.' porte les onglets de tête de son menu');

				$mainTabs = $template->mainTabs;
				$this->main($template);
				$this->assertEquals($mainTabs, $template->mainTabs, $name.' perd les onglets de tête que sa vue pose');
			}

		}

		$this->connect($this->userProducer);

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$urls = [
			'contrats côté ferme' => ContractUi::url($eStructureProducer, $eContract['producer']),
			'souscription côté ferme' => SubscriptionUi::url($eStructureProducer, $eSubscription)
		];

		foreach($urls as $name => $url) {

			$rendered = $this->renderRoute($url, $data, $template);

			if($this->assertFalse(class_exists($rendered, FALSE), $name.' ('.$url.') ne se rend pas : '.(class_exists($rendered, FALSE) ? $rendered : ''))) {
				$this->assertTrue($template instanceof \StructureTemplate, 'témoin : '.$name.' ne se rend pas sous le gabarit d\'une ferme');
				$this->assertEquals(['selling', 'amap'], [$template->nav, $template->subNav], $name.' n\'est plus rangé sous Commercialisation');
			}

		}

	}

	/**
	 * La tête que le gabarit rend autour de la vue (`AmapTemplate::getMain()`, protégée) : `renderRoute()`
	 * ne rejoue que la vue sur un gabarit neuf, et c'est au rendu de la tête que le menu pose ses onglets.
	 */
	private function main(\Template $template): void {
		new \ReflectionMethod($template, 'getMain')->invoke($template, '');
	}

	/**
	 * Les jetons de la barre du bas du téléphone (`AmapTemplate::getBarTabs()`, protégée), que le gabarit
	 * rend autour de la vue comme sa tête.
	 */
	private function bar(\Template $template): array {
		return new \ReflectionMethod($template, 'getBarTabs')->invoke($template);
	}

	/**
	 * Sans `build()` : la liste des fonctionnalités se pose telle quelle, ce que le formulaire des
	 * paramètres vérifierait (une clé connue par fonctionnalité) étant écrit ici en dur.
	 */
	private function features(array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($this->getStructure($this->amap));
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

}
?>
