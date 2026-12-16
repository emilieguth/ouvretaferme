<?php
namespace amap;

/**
 * Une AMAP sous le bandeau de groupe (`AmapTemplate`), jamais sous le gabarit d'une ferme, dont
 * `StructureTemplate::build()` la refuse : une vue oubliée ne se voit qu'en ouvrant sa page, et la
 * garde la rend introuvable au lieu de la servir sous le mauvais menu.
 *
 * Ce qui s'y prouve, page entière rendue, gabarit compris (`renderRoute()`) :
 * 1. le bureau, toutes fonctionnalités allumées, ouvre chaque page de chaque menu que
 *    `MenuLib::getAmapGroupMenus()` lui donne, les écrans partagés avec une ferme qu'aiguille
 *    `DynamicAction` (équipe, fiche d'un membre, profil, informations, adresse d'envoi, historique,
 *    abonnement, notifications et leurs réglages), l'API exceptée, que `Structure::acceptApiAccess()`
 *    ferme à une AMAP, et les écrans qu'aucun menu ne nomme (feuille de distribution, fiche d'un
 *    producteur, ses contrats et leurs onglets, inscription, souscription, fiche d'un adhérent,
 *    réglages de Paramètres) ;
 * 2. chacun de ces écrans a un titre, que la bande claire porte : sans titre, le gabarit ne rend pas
 *    la bande (`GroupTemplate::getMasthead()`), et l'écran perd sa vignette et ses onglets. Seul le
 *    tableau de bord d'une saison s'en passe, sa bande étant celle de la saison ;
 * 3. l'adhérent ouvre Mon espace et chacune de ses pages, la souscription et sa fiche, le partage,
 *    puis, retiré par le bureau, son accueil, chacun avec son titre ;
 * 4. un compte sans adhésion à l'AMAP n'ouvre aucune page du bureau, refusé pour défaut de droit
 *    (`NotAllowedAction`) et non par la garde de `StructureTemplate::build()`.
 *
 * Le menu d'un lecteur anonyme ou d'un compte tiers s'éprouve sur les deux pages qui les
 * reçoivent : `CharterTest` pour la charte, `SubscriptionInvitationTest` pour l'invitation.
 *
 * Décor : `SubscriptionFixtureTest`, une saison tenue par un producteur, un contrat ouvert, et Lison,
 * adhérente reliée au compte salarié du décor, qui y a souscrit. `USER` est l'administrateur de
 * l'AMAP. Le tout dans la transaction annulée de chaque méthode.
 *
 * Lancement : dev/test package=amap file=GroupTemplate
 */
class GroupTemplateTest extends SubscriptionFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function testBureauOpensEveryPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $eContract, $eDistribution, $eSubscription, $eCustomer] = $this->member();

		$this->connect(self::USER);

		$urls = $this->getUrls($eStructure) + $this->getUrlsScene($eStructure, $eContract, $eDistribution, $eSubscription, $eCustomer);

		// Le tableau de bord d'une saison porte sa propre bande, celle de la saison, dans le corps.
		$this->assertTitled('amap-dashboard', $urls['amap-dashboard'], FALSE);

		unset($urls['amap-dashboard']);

		foreach($urls as $name => $url) {
			$this->assertTitled($name, $url);
		}

	}

	public function testMemberOpensEveryPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, , , $eSubscription, $eCustomer, $cContractOpen] = $this->member();

		$this->connect($this->userEmployee);

		foreach($this->getUrlsMember($eStructure, $cContractOpen, $eSubscription) as $name => $url) {
			$this->assertTitled($name, $url);
		}

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]]);

		$this->assertEquals(\ReloadAction::class, $action === NULL ? NULL : get_class($action), 'témoin : le bureau ne retire pas l\'adhérente');

		$this->connect($this->userEmployee);

		$this->assertTitled('retired', HomeUi::url($eStructure));

	}

	public function testOutsiderIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);
		$this->features(['duties', 'remind', 'membership', 'form', 'charter']);

		$urls = $this->getUrls($this->getStructure($this->amap));

		$this->connect($this->userEmployee);

		foreach($urls as $name => $url) {
			$this->assertEquals(\NotAllowedAction::class, $this->renderRoute($url), $name.' ('.$url.') ne refuse pas un compte sans adhésion pour défaut de droit');
		}

	}

	/**
	 * Le bureau dépose un bandeau sur son AMAP, comme un réseau (`StructureBannerLib::buildElement()`), et
	 * la photo couvre la tête de chaque écran (`GroupTemplate::getBandMedia()`), sous le voile que la
	 * feuille pose sur `.community-header-media` : c'est la classe que le test lit. « Supprimer cette
	 * photo » rend la tête à son aplat. La teinte de l'AMAP reste posée sur le bandeau dans les deux cas,
	 * la bande claire et la pastille de l'onglet la lisant.
	 */
	public function testBureauSetsBanner(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);
		$eStructure = $this->getStructure($this->amap);

		$this->assertEquals([TRUE, NULL], [$eStructure->acceptBanner(), $eStructure['banner']], 'témoin : l\'AMAP du décor n\'accepte pas de bandeau, ou en porte déjà un');

		// Sans fichier, la page refuse l'image seulement après avoir accepté l'élément : un refus de
		// l'AMAP lèverait `NotAllowedAction` avant.
		$action = $this->executePageAction('media/:put', ['type' => 'structure-banner', 'id' => $eStructure['id']]);
		$this->assertEquals(\FailAction::class, $action === NULL ? NULL : get_class($action), 'le bureau ne peut pas déposer de bandeau sur son AMAP');

		$this->connect($this->userEmployee);

		$action = $this->executePageAction('media/:put', ['type' => 'structure-banner', 'id' => $eStructure['id']]);
		$this->assertEquals(\NotAllowedAction::class, $action === NULL ? NULL : get_class($action), 'un compte hors du bureau dépose un bandeau sur l\'AMAP');

		$this->connect(self::USER);

		$this->assertBand($eStructure, FALSE, 'sans bandeau');

		// Ce que `MediaLib::saveElement()` écrit après le dépôt d'un fichier, qui demanderait le stockage.
		$eStructure['banner'] = '629e610b2f8643618faj#A9B958001';
		\structure\Structure::model()
			->select('banner')
			->update($eStructure);

		$this->forgetSeed();

		$this->assertBand($eStructure, TRUE, 'avec bandeau');

		$action = $this->executePageAction('media/:delete', ['type' => 'structure-banner', 'id' => $eStructure['id']]);
		$this->assertEquals(\ViewAction::class, $action === NULL ? NULL : get_class($action), 'le bureau ne peut pas supprimer le bandeau de son AMAP');

		$this->forgetSeed();

		$this->assertBand($this->getStructure($this->amap), FALSE, 'bandeau supprimé');

	}

	private function assertBand(\structure\Structure $eStructure, bool $banner, string $case): void {

		$rendered = $this->renderRoute(\structure\StructureUi::urlConnected('/historique', $eStructure), $data, $template);

		if($this->assertFalse(class_exists($rendered, FALSE), $case.', l\'écran ne se rend pas : '.(class_exists($rendered, FALSE) ? $rendered : '')) === FALSE) {
			return;
		}

		$band = new \ReflectionMethod($template, 'getBand')->invoke($template);
		$header = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$band.'</body></html>', LIBXML_NOERROR)->body->firstElementChild;

		$styles = [];

		foreach($header->children as $child) {
			if($child->classList->contains('community-header-media')) {
				$styles[] = $child->getAttribute('style');
			}
		}

		if($banner) {
			$this->assertEquals(['background-image: url('.new \media\StructureBannerUi()->getUrlByElement($eStructure, 'l').')'], $styles, $case.', la photo de l\'AMAP ne couvre pas la tête');
		} else {
			$this->assertEquals([], $styles, $case.', la tête porte une photo');
		}

		$this->assertEquals(\structure\StructureUi::getCommunityColorStyle($eStructure), $header->hasAttribute('style') ? ' style="'.$header->getAttribute('style').'"' : '', $case.', le bandeau perd la teinte de l\'AMAP');

	}

	/**
	 * Les adresses de chaque page de chaque menu, sous la clé `<menu>/<page>` de `MenuUi::getEntry()`,
	 * puis celles des écrans partagés avec une ferme, que les menus ne nomment pas tous. La page de
	 * l'abonnement suit le package `subscription`, que la copie publique ne porte pas.
	 */
	private function getUrls(\structure\Structure $eStructure): array {

		$urls = [];

		foreach(new \structure\StructureAmapUi()->getGroupTabs($eStructure, \structure\MenuLib::getAmapGroupMenus($eStructure)) as $menu => $tab) {

			if($tab['pages'] === []) {
				$urls[$menu] = $tab['href'];
			}

			foreach($tab['pages'] as $page => $tabPage) {
				$urls[$menu.'/'.$page] = $tabPage['href'];
			}

		}

		$eMember = \structure\MemberLib::getByUserAndStructure($this->getUser(self::USER), $eStructure);

		$urls += [
			'members' => '/ferme/'.$eStructure['id'].'/equipe',
			'member' => '/structure/member:show?id='.$eMember['id'],
			'profile' => '/structure/structure:updateProfile?id='.$eStructure['id'],
			'profile-edit' => '/structure/structure:updateProfileEdit?id='.$eStructure['id'],
			'update' => '/structure/structure:update?id='.$eStructure['id'],
			'email' => '/structure/configuration:updateEmail?id='.$eStructure->conf()['id'],
			'log' => \structure\StructureUi::urlConnected('/historique', $eStructure),
			'notifications' => \notification\NotificationUi::url($eStructure),
			'notifications-settings' => \notification\NotificationUi::urlSettings($eStructure)
		];

		if(\Package::exists('subscription')) {
			$urls['subscription'] = '/ferme/'.$eStructure['id'].'/abonnement';
		}

		return $urls;

	}

	/**
	 * Les adresses des écrans du bureau qu'aucun menu ne nomme, chacun sur le décor : la feuille d'une
	 * distribution, la fiche du producteur, ses contrats, la création d'un contrat, chaque onglet de la
	 * fiche du contrat, l'inscription d'un adhérent, sa souscription et sa fiche, puis les réglages que
	 * Paramètres ouvre.
	 */
	private function getUrlsScene(\structure\Structure $eStructure, Contract $eContract, Distribution $eDistribution, Subscription $eSubscription, \selling\Customer $eCustomer): array {

		$eProducer = $eContract['producer'];

		$urls = [
			'sheet' => SheetUi::url($eDistribution),
			'producer' => ProducerUi::urlSheet($eProducer),
			'contracts' => ContractUi::url($eStructure, $eProducer),
			'contract-create' => ContractUi::urlCreate($eStructure, $eProducer)
		];

		// Le bilan ne s'ouvre que sur un contrat dont toutes les saisons sont closes, ce que le décor ne fait pas.
		foreach(['', 'attente', 'distributions', 'produits', 'reglages'] as $tab) {
			$urls['contract/'.($tab === '' ? 'conditions' : $tab)] = ContractUi::urlContract($eStructure, $eContract, $tab);
		}

		return $urls + [
			'enroll' => SubscriptionUi::urlEnrollCollective($eContract),
			'subscription-collective' => SubscriptionUi::urlCollective($eSubscription),
			'customer' => CustomerUi::url($eCustomer),
			'settings/form' => ConfigurationUi::urlForm($eStructure),
			'settings/charter' => ConfigurationUi::urlCharterSettings($eStructure),
			'settings/membership' => ConfigurationUi::urlMembership($eStructure),
			'settings/duty' => ConfigurationUi::urlDuty($eStructure),
			'settings/remind' => ConfigurationUi::urlRemind($eStructure)
		];

	}

	/**
	 * Les adresses de l'adhérente : chaque page de Mon espace, la souscription d'un contrat qu'elle ne
	 * tient pas, seul ou dans une sélection de deux, la fiche de sa souscription et le partage d'un
	 * contrat.
	 */
	private function getUrlsMember(\structure\Structure $eStructure, \Collection $cContractOpen, Subscription $eSubscription): array {

		return [
			'home' => HomeUi::url($eStructure),
			'distribution' => HomeUi::urlSpace($eStructure, 'distribution'),
			'contract' => HomeUi::urlSpace($eStructure, 'contract'),
			'payment' => HomeUi::urlSpace($eStructure, 'payment'),
			'duty' => VolunteerUi::url($eStructure),
			'membership' => HomeUi::urlSpace($eStructure, 'membership'),
			'discover' => HomeUi::urlSpace($eStructure, 'discover'),
			'subscribe' => SubscriptionUi::urlSubscribe($eStructure, $cContractOpen->first()),
			'subscribe-selection' => SubscriptionUi::urlSubscribeSelection($eStructure, $cContractOpen->getIds()),
			'subscription' => SubscriptionUi::urlSubscription($eStructure, $eSubscription),
			'share' => SubscriptionInvitationUi::urlAnswer($eStructure)
		];

	}

	private function assertTitled(string $name, string $url, bool $titled = TRUE): void {

		$rendered = $this->renderRoute($url, $data, $template);

		if(
			$this->assertFalse(class_exists($rendered, FALSE), $name.' ('.$url.') ne se rend pas sous le bandeau de l\'AMAP : '.(class_exists($rendered, FALSE) ? $rendered : '')) and
			$titled
		) {
			$this->assertTrue($template->getTitle() !== '', $name.' ('.$url.') n\'a pas de titre, et le gabarit ne lui rend pas de bande');
		}

	}

	/**
	 * Le décor, toutes fonctionnalités allumées, et Lison, adhérente reliée au compte salarié, qui a
	 * souscrit au contrat, puis deux autres contrats ouverts qu'elle ne tient pas. Rend l'AMAP, le
	 * contrat, sa première distribution, la souscription, la fiche de Lison et les deux autres contrats.
	 */
	private function member(): array {

		$this->connect(self::USER);

		[$eStructure, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		// La souscription précède les fonctionnalités : la cotisation allumée, elle demanderait une
		// adhésion que le décor n'a pas à poser.
		$eCustomer = $this->customer($eStructure, 'Lison', $this->getUser($this->userEmployee));
		$eSubscription = $this->engage($eStructure, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eContractSecond = $this->contractOther($eStructure, $eContract, $cDistribution, $eProduct);
		$eContractThird = $this->contractOther($eStructure, $eContract, $cDistribution, $eProduct);

		$cContractOpen = new \Collection([
			$eContractSecond['id'] => $eContractSecond,
			$eContractThird['id'] => $eContractThird
		]);

		// Sans `build()` : le décor veut une adhésion telle quelle, sans laquelle la souscription de
		// plusieurs contrats ramène à la liste, et le formulaire du bureau n'est pas ce qui s'éprouve ici.
		$eMembership = MembershipLib::getNew($eStructure, $eCustomer);
		$eMembership['amount'] = 10.0;
		$eMembership['startAt'] = $this->day(-10);
		$eMembership['endAt'] = $this->day(300);
		MembershipLib::create($eMembership);

		$this->features(['duties', 'remind', 'membership', 'form', 'charter']);

		return [$this->getStructure($eStructure['id']), ContractLib::getById($eContract['id']), $cDistribution->first(), SubscriptionLib::getById($eSubscription['id']), \selling\CustomerLib::getById($eCustomer['id']), $cContractOpen];

	}

	/** Les fonctionnalités de l'AMAP, posées hors formulaire, que `FeatureTest` éprouve. */
	private function features(array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($this->getStructure($this->amap));
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

}
?>
