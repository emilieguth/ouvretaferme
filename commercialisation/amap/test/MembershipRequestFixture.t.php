<?php
namespace amap;

/**
 * Le décor des demandes d'adhésion, partagé par `MembershipRequestTest` (le formulaire public et
 * l'écran du bureau) et par `MembershipRequestCapacityTest` (ce que les écrans font de la capacité) :
 * les réglages du formulaire, une demande déposée par le chemin du produit, l'écran du bureau, les
 * foyers du collectif et un client posé par `build()`.
 *
 * Les aides vivaient en double dans les deux fichiers (J-1, solution du 05/10) ; quand
 * leurs signatures différaient, c'est la plus large qui est restée, et un appel de la plus étroite
 * lui passe ce qu'elle supposait.
 *
 * Aucune méthode de test ici : c'est un décor, comme `AmapFixtureTest` dont il hérite. La
 * transaction reste ouverte par chacun des deux tests : `TransactionSentinel` la déclare fichier
 * par fichier.
 */
class MembershipRequestFixtureTest extends AmapFixtureTest {

	protected function pathCreate(): string {
		return 'amap/'.$this->amap.'/adherer/:doCreate';
	}

	/** Ce qu'un foyer envoie, complété par la méthode qui a besoin d'autre chose. */
	protected function input(array $fields = []): array {

		// ⚠️ `+` garde la clé de gauche : ce que la méthode passe doit donc venir en premier, sans quoi
		// un prénom ou une adresse propres au cas seraient silencieusement remplacés par le défaut.
		// Le tarif est celui que le formulaire poste en champ caché quand l'AMAP n'en a qu'un.
		return $fields + [
			'firstName' => 'Camille',
			'lastName' => 'zzTest D3',
			'email' => 'zztest.camille@example.org',
			'phone' => '0639980000',
			'price' => $this->cMembershipPrice->empty() ? NULL : (string)$this->cMembershipPrice->first()['id']
		];

	}

	/** Les tarifs posés par le dernier `configure()`, que `input()` choisit comme le ferait le foyer. */
	protected \Collection $cMembershipPrice;

	public function init(): void {

		parent::init();

		$this->cMembershipPrice = new \Collection();

	}

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

	}

	protected function getTransactionModel(): \ModuleModel {
		return MembershipRequest::model();
	}

	/**
	 * Les réglages du formulaire, posés en entier à chaque fois : aucune méthode n'hérite de l'autre.
	 *
	 * Sans `$fields`, le formulaire ouvre tous ses champs facultatifs, la charte comprise : un appel qui
	 * dépose une demande sans cocher la charte passe donc `fields: []`. La charte est toujours rédigée,
	 * sans quoi la case ne serait pas demandée ; `CharterTest` éprouve le collectif qui n'en a pas.
	 */
	protected function configure(\structure\Structure $eStructure, ?array $features = NULL, ?array $fields = NULL, ?float $amount = NULL, ?int $capacity = NULL, bool $emailForm = FALSE): Configuration {

		$eConfiguration = $this->inStructure($eStructure, function() use($eStructure, $features, $fields, $capacity, $emailForm, $amount) {

			$eConfiguration = ConfigurationLib::readByStructure($eStructure);

			// Le décor écrit une charte : elle reste allumée, quelles que soient les fonctionnalités demandées.
			$eConfiguration['features'] = [...($features ?? ['form']), 'charter'];
			$eConfiguration['formFields'] = $fields ?? MembershipRequest::FIELDS;
			$eConfiguration['formCapacity'] = $capacity;
			$eConfiguration['emailForm'] = $emailForm;
			$eConfiguration['charter'] = new \editor\XmlLib()->fromHtml('<p>Chaque adhérent assure au moins deux permanences par saison.</p>');

			ConfigurationLib::update($eConfiguration, ['features', 'formFields', 'formCapacity', 'emailForm', 'charter']);

			$this->cMembershipPrice = $this->setMembershipPrice($eStructure, $amount);

			return $eConfiguration;

		});
		$eConfiguration['cMembershipPrice'] = $this->cMembershipPrice;

		// ⚠️ `ConfigurationLib::getByStructure()` mémoïse la ligne par id de structure pour tout le
		// processus : sans cette purge, l'écran du bureau lirait les réglages d'avant l'écriture.
		$this->forgetSeed();

		return $eConfiguration;

	}

	/**
	 * Une demande déposée par le chemin du produit et confirmée par le lien de son e-mail, pour les
	 * méthodes qui pèsent ce qui vient après : c'est la demande que le bureau voit.
	 */
	protected function receive(\structure\Structure $eStructure, array $fields = []): MembershipRequest {

		$action = $this->executePage($this->pathCreate(), $this->input($fields));

		// Un POST refusé laisserait la relecture ci-dessous rendre la dernière demande reçue, ou un
		// élément vide dont `amount` vaut NULL : ce que l'appelant pèse ensuite ne prouverait rien.
		$this->assertEquals([\ViewAction::class, NULL], $action, 'la demande est bien reçue, file pleine comprise');

		$eMembershipRequest = $this->lastRequest($eStructure);

		// Une adresse déjà en attente ne crée pas de demande : la dernière reçue est alors celle d'avant,
		// peut-être déjà confirmée, et le lien ne se suit qu'une fois qu'il reste à suivre.
		if($eMembershipRequest['confirmedAt'] === NULL) {
			$this->confirm($eMembershipRequest);
			$eMembershipRequest = $this->lastRequest($eStructure);
		}

		return $eMembershipRequest;

	}

	/** Le lien de l'e-mail, suivi par la personne qui a fait la demande. */
	protected function confirm(MembershipRequest $e): void {

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage('amap/'.$this->amap.'/adherer/confirmer', ['token' => $e['token']], 'GET'), 'le lien de l\'e-mail se suit');

	}

	protected function lastRequest(\structure\Structure $eStructure): MembershipRequest {

		return MembershipRequest::model()
			->select(MembershipRequest::getSelection())
			->whereAmap($eStructure)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * Le titre et le corps de l'écran du bureau, rendus sur ce que sa page prépare.
	 *
	 * `renderView()` ne poste rien, et l'onglet demandé voyage en `tab` : la vue est donc rejouée
	 * ici sur les trois méthodes qu'elle appelle, dans son ordre.
	 */
	protected function screen(?string $tab = NULL, bool $select = FALSE): string {

		$data = $this->screenData($tab, $select);

		$uiMembershipRequest = new MembershipRequestUi();

		return $uiMembershipRequest->getTitle($data->eStructure)
			.$uiMembershipRequest->getFilters($data->eStructure, $data->counts, $data->tab)
			.$uiMembershipRequest->getList($data->eStructure, $data->eConfiguration, $data->cMembershipRequest, $data->counts, $data->households, $data->tab, $data->membership, $data->ranked, $data->select);

	}

	/** Ce que la page des demandes prépare pour la vue, sur l'onglet `$tab`, en sélection avec `$select`. */
	protected function screenData(?string $tab = NULL, bool $select = FALSE): \stdClass {

		$input = array_filter(['tab' => $tab, 'select' => $select ? '1' : NULL], fn($value) => $value !== NULL);

		$action = $this->executePageAction('ferme/'.$this->amap.'/demandes', $input, 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Les foyers du collectif, comptés comme l'écran des adhérents les compte : la raison de ce choix est sur `formCapacity` dans `amap.yml`. */
	protected function countHouseholds(\structure\Structure $eStructure): int {
		return \selling\CustomerLib::getCountsByStructure($eStructure)[\selling\Customer::ACTIVE];
	}

	protected function createCustomer(\structure\Structure $eStructure, string $firstName, string $email): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => 'zzTest D3',
			'email' => $email,
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client '.$firstName.' refusé : '.json_encode($fw->get())));

		// La fiche est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eCustomer) {

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

}
?>
