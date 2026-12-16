<?php
namespace amap;

/**
 * Les fonctionnalités d'une AMAP ferment-elles bien ce qu'elles annoncent ?
 *
 * `Configuration::FEATURES` dit ce qu'une AMAP allume ou éteint, et `Configuration::hasFeature()`
 * est la seule façon de le lire. Les modules qui en dépendent (permanences, adhésions) n'existent
 * pas encore : ceux qui les écriront travailleront dans un autre lot, sans raison d'ouvrir ce
 * fichier. D'où cette sentinelle, qui déclare pour chaque entité de `amap.yml` la fonctionnalité
 * qui la ferme, et échoue dès qu'un module lié existe sans la lire.
 *
 * Elle compare dans les deux sens : l'entité apparue sans déclaration, et la déclaration devenue
 * fausse parce que l'entité ou la fonctionnalité a disparu.
 *
 * Lancement : dev/test package=amap file=FeatureSentinel
 */
class FeatureSentinelTest extends \Test {

	/**
	 * Chaque entité de `amap.yml`, avec la fonctionnalité qui la ferme (ou NULL) et la raison.
	 */
	const CARRIERS = [
		'Configuration' => [NULL, 'porte les interrupteurs eux-mêmes'],
		'Contract' => [NULL, 'le contrat est le cœur de l\'AMAP, il ne s\'éteint pas'],
		'ContractExclusion' => [NULL, 'suit son contrat'],
		'ContractProduct' => [NULL, 'suit son contrat'],
		'ContractWaiting' => [NULL, 'suit son contrat'],
		'CustomerLink' => [NULL, 'relie un adhérent à sa fiche chez un producteur, qu\'aucune fonctionnalité n\'éteint'],
		'Distribution' => [NULL, 'la distribution existe sans permanences'],
		'DistributionContent' => [NULL, 'suit sa distribution'],
		'DistributionHolder' => [NULL, 'suit sa distribution'],
		'Duty' => ['duties', 'un poste de permanence'],
		'DutyExemption' => [NULL, 'la dispense d\'un adhérent par le bureau, gardée quand les permanences s\'éteignent et rendue à leur rallumage, comme l\'arrêt d\'un e-mail (RemindStop)'],
		'Membership' => ['membership', 'une cotisation payée'],
		'MembershipPrice' => [NULL, 'un réglage de la cotisation, gardé quand elle s\'éteint comme les colonnes de Configuration'],
		'MembershipRequest' => ['form', 'une demande déposée par le formulaire public'],
		'Producer' => [NULL, 'un producteur livre l\'AMAP, rien ne l\'éteint'],
		'Referent' => [NULL, 'suit son producteur'],
		'RemindStop' => [NULL, 'l\'arrêt d\'un e-mail par un adhérent, gardé quand les rappels s\'éteignent comme leurs délais sur Configuration, et rendu à leur rallumage'],
		'RemindUnpaid' => [NULL, 'la trace d\'une vente rappelée par la relance des impayés, gardée quand les rappels s\'éteignent pour qu\'un rallumage ne la relance pas une seconde fois'],
		'Subscription' => [NULL, 'suit son contrat'],
		'SubscriptionDistribution' => [NULL, 'suit sa souscription'],
		'SubscriptionDistributionProduct' => [NULL, 'suit sa date de souscription'],
		'SubscriptionInvitation' => [NULL, 'suit sa souscription'],
		'SubscriptionPayment' => [NULL, 'suit sa souscription'],
		'SubscriptionRequest' => [NULL, 'suit sa souscription'],
		'Volunteer' => ['duties', 'une inscription à un poste de permanence (Volunteer.duty)'],
	];

	/**
	 * Les fonctionnalités qui ne ferment aucune entité, avec la raison.
	 */
	const WITHOUT_MODULE = [
		'remind' => 'les rappels aux adhérents ferment les passes de RemindLib, qui lisent hasFeature(), et leurs délais vivent sur Configuration, sans entité à eux',
		'charter' => 'la charte vit sur Configuration, texte et PDF, et Configuration::hasCharter() la lit pour tout ce qui la propose, sans entité à elle',
		'shop' => 'la boutique en ligne ferme la commande par date, qui vit sur un contrat (Contract.profile) et dans la boutique du package shop, sans entité à elle',
	];

	/**
	 * Les entités fermées par une fonctionnalité qui n'ont pas encore de module, avec le lot qui
	 * l'écrira. Le lot qui crée le module retire sa ligne, et lit la fonctionnalité.
	 */
	const PENDING = [
	];

	public function testFeaturesAreDeclaredOnce(): void {

		foreach(Configuration::FEATURES as $feature) {
			$this->assertTrue(is_string($feature), 'une fonctionnalité est une clé texte');
		}

		$this->assertEquals([], array_keys(array_filter(array_count_values(Configuration::FEATURES), fn(int $count) => $count > 1)), 'aucune fonctionnalité déclarée deux fois');

		$labels = array_keys(ConfigurationUi::getFeatureLabels());

		$this->assertEquals([], array_values(array_diff(Configuration::FEATURES, $labels)), 'fonctionnalités sans nom dans ConfigurationUi::getFeatureLabels() : '.implode(', ', array_diff(Configuration::FEATURES, $labels)));
		$this->assertEquals([], array_values(array_diff($labels, Configuration::FEATURES)), 'noms de fonctionnalités qui ne sont plus déclarées : '.implode(', ', array_diff($labels, Configuration::FEATURES)));
		$this->assertEquals(Configuration::FEATURES, $labels, 'les libellés suivent l\'ordre de la déclaration');

	}

	/**
	 * Une fonctionnalité allumée déroule sous sa carte les réglages qui la règlent
	 * (`ConfigurationUi::getFeature()`), lus dans `ConfigurationUi::getFeatureSettings()` : une
	 * fonctionnalité sans entrée lèverait au rendu de sa carte, le jour où une AMAP l'allume.
	 *
	 * L'inventaire est celui des écrans de réglage, pas celui des fonctionnalités : une entrée vide
	 * ouvrirait sous la carte un pli sans ligne, elle est donc refusée comme une entrée absente.
	 */
	public function testEveryFeatureHasItsSettings(): void {

		$eConfiguration = $this->getConfigurationDefault();

		// La méthode est protégée, seules les cartes la lisent.
		$method = new \ReflectionMethod(ConfigurationUi::class, 'getFeatureSettings');

		$missing = [];
		$empty = [];
		$malformed = [];

		foreach(Configuration::FEATURES as $feature) {

			try {
				$settings = $method->invoke(NULL, $eConfiguration, $feature);
			} catch(\UnhandledMatchError) {
				$missing[] = $feature;
				continue;
			}

			if($settings === []) {
				$empty[] = $feature;
			}

			foreach($settings as $setting) {

				if(
					is_array($setting) === FALSE or
					array_keys($setting) !== [0, 1, 2] or
					is_string($setting[0]) === FALSE or str_starts_with($setting[0], '/') === FALSE or
					is_string($setting[1]) === FALSE or $setting[1] === '' or
					is_string($setting[2]) === FALSE or $setting[2] === ''
				) {
					$malformed[] = $feature;
				}

			}

		}

		$this->assertEquals([], $missing, 'fonctionnalités sans entrée dans ConfigurationUi::getFeatureSettings(), dont la carte allumée lèverait : '.implode(', ', $missing));
		$this->assertEquals([], $empty, 'fonctionnalités dont l\'entrée de ConfigurationUi::getFeatureSettings() ne mène à aucun écran de réglage : '.implode(', ', $empty));
		$this->assertEquals([], array_values(array_unique($malformed)), 'fonctionnalités dont un réglage n\'est pas une adresse suivie d\'un libellé et d\'une valeur : '.implode(', ', array_unique($malformed)));

	}

	/**
	 * Une ligne de réglages telle qu'une AMAP neuve la reçoit, aux défauts du schéma, avec ce que la
	 * page prépare pour les rangées. Elle est montée à la main, sans `build()` ni base : la sentinelle
	 * ne lit que ce que la carte rend, et `build()` n'aurait rien à valider sur des défauts.
	 */
	private function getConfigurationDefault(): Configuration {

		$eConfiguration = new Configuration();

		foreach(Configuration::model()->getProperties() as $property) {
			$eConfiguration[$property] = Configuration::model()->getDefaultValue($property);
		}

		$eConfiguration['amap'] = new \structure\Structure(['id' => 0]);
		$eConfiguration['cMembershipPrice'] = new \Collection();
		$eConfiguration['membershipPriceFrom'] = NULL;
		$eConfiguration['membershipPriceTo'] = NULL;
		$eConfiguration['orderStartWeekday'] = NULL;
		$eConfiguration['orderEndWeekday'] = NULL;
		$eConfiguration['settings'] = StartLib::getSettings($eConfiguration);
		$eConfiguration['cMethodAccepted'] = new \Collection();
		$eConfiguration['eShop'] = new \shop\Shop();

		return $eConfiguration;

	}

	public function testEveryEntityIsDeclared(): void {

		$entities = array_keys(yaml_parse_file(\dev\SentinelLib::getRoot().'/commercialisation/amap/amap.yml'));
		$declared = array_keys(self::CARRIERS);

		$missing = array_diff($entities, $declared);
		$stale = array_diff($declared, $entities);

		$this->assertEquals([], array_values($missing), 'entités de amap.yml sans déclaration dans CARRIERS : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'entités déclarées dans CARRIERS qui ne sont plus dans amap.yml : '.implode(', ', $stale));

	}

	public function testEveryFeatureHasACarrier(): void {

		$carried = array_merge(
			array_filter(array_column(self::CARRIERS, 0)),
			array_keys(self::WITHOUT_MODULE)
		);

		$missing = array_diff(Configuration::FEATURES, $carried);
		$stale = array_diff($carried, Configuration::FEATURES);

		$this->assertEquals([], array_values($missing), 'fonctionnalités qui ne ferment rien et ne sont pas déclarées dans WITHOUT_MODULE : '.implode(', ', $missing));
		$this->assertEquals([], array_values(array_unique($stale)), 'fonctionnalités déclarées qui ne sont plus dans Configuration::FEATURES : '.implode(', ', array_unique($stale)));

		$both = array_intersect(array_filter(array_column(self::CARRIERS, 0)), array_keys(self::WITHOUT_MODULE));

		$this->assertEquals([], array_values(array_unique($both)), 'fonctionnalités à la fois portées par une entité et déclarées sans module : '.implode(', ', array_unique($both)));

	}

	/**
	 * Le contrat laissé à D3 et F1 : un module fermé par une fonctionnalité la lit.
	 *
	 * Une entité encore sans module est déclarée dans `PENDING`, pour qu'un vert ne passe pas pour une
	 * vérification faite, et le module qui arrive fait échouer sa ligne. `Membership` l'a quittée
	 * avec D2.
	 */
	public function testEveryCarrierReadsItsFeature(): void {

		$unread = [];
		$absent = [];

		foreach(self::CARRIERS as $entity => [$feature]) {

			if($feature === NULL) {
				continue;
			}

			$path = $this->getModulePath($entity);

			if(is_file($path) === FALSE) {
				$absent[] = $entity;
				continue;
			}

			if($this->mentionsHasFeature($path, $feature) === FALSE) {
				$unread[] = $entity.' ('.$feature.')';
			}

		}

		$this->assertEquals([], $unread, 'modules fermés par une fonctionnalité qui ne nomment nulle part Configuration::hasFeature() : '.implode(', ', $unread));

		$pending = array_keys(self::PENDING);

		$this->assertEquals([], array_values(array_diff($absent, $pending)), 'entités sans module qui ne sont pas déclarées dans PENDING : '.implode(', ', array_diff($absent, $pending)));
		$this->assertEquals([], array_values(array_diff($pending, $absent)), 'modules écrits encore déclarés dans PENDING, ligne à retirer : '.implode(', ', array_diff($pending, $absent)));

	}

	private function getModulePath(string $entity): string {
		return \dev\SentinelLib::getRoot().'/commercialisation/amap/module/'.$entity.'.e.php';
	}

	/**
	 * Cherche le texte `hasFeature('<feature>')` dans le fichier, sans l'analyser : un module qui
	 * ne nomme nulle part sa fonctionnalité ne la lit sûrement pas, l'inverse ne se prouve pas
	 * ainsi et la mention en commentaire suffirait. C'est un inventaire, pas un contrôle d'appel.
	 *
	 * Le chemin est un argument pour que la preuve d'échec lise un fichier hors de l'arbre : un
	 * module factice posé dans `amap/module/` serait vu des autres sessions et du générateur.
	 */
	private function mentionsHasFeature(string $path, string $feature): bool {
		return str_contains(file_get_contents($path), 'hasFeature(\''.$feature.'\')');
	}

}
?>
