<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Les réponses sans compte d'un réseau (`quotation\Response`) : où leurs prix entrent,
 * et où ils n'entrent pas.
 *
 * Ce n'est pas un test d'inventaire mais un test de **comportement** : il joue un vrai
 * `ReferenceLib::computeDay()` et regarde ce qui en sort. Ce qu'il tient, et que rien
 * d'autre ne tient : la mercuriale générale ne lit pas ces prix, deux réponses de même
 * identité restent deux contributeurs, une réponse retirée cesse de peser, et un lien
 * personnel ramène toujours sur la même ligne.
 *
 * ⚠️ La garantie ne vient pas d'un filtre en aval mais d'un seul point,
 * `ReferenceLib::getResponseAreas()`, qui ne sait rendre que les zones du réseau :
 * `(COMMUNITY, <id>)`, et `(COMMUNITY_DEPARTMENT, <id>-<département>)` quand le code
 * postal donne un département. Le contrôle (b) le mesure par le résultat plutôt que par
 * le code : l'arrêté des autres niveaux doit être **identique** avec et sans les réponses.
 *
 * ⚠️ **Le décor est monté ici et jamais emprunté**, sauf une ferme, semée à part :
 * `getDaily()` charge la structure pour lui trouver ses zones, un identifiant inventé
 * rendrait un élément vide et la ligne serait écartée. La ferme doit donc exister en base,
 * porter un code postal français et tomber dans une zone cotée. Elle est semée une fois dans
 * `init()`, hors transaction et retrouvée par son nom ensuite : `StructureLib::create()` émet
 * un `CREATE DATABASE`, qui validerait la transaction d'une méthode.
 *
 * Lancement : dev/test package=quotation file=Response
 */
class ResponseTest extends \Test {

	use QuotationBaseFixture;

	/**
	 * Une date qui n'appartient à rien : la transaction protège la base, mais un décor
	 * qui recouvrirait un arrêté réel rendrait les mesures illisibles pendant qu'il vit.
	 * ⚠️ `computeDay()` efface la journée entière avant de l'écrire.
	 */
	const DATE = '2020-02-11';

	/** Le groupe du décor, hors de toute numérotation réelle. */
	const COMMUNITY = 999501;

	/** Son adresse : les liens de la page, des e-mails et des relances la portent. */
	const COMMUNITY_FQN = 'zztest-reseau-responseai';

	/** Le hash de la collecte d'un écran rendu hors de la base, dans l'alphabet de `Collect::HASH_ALPHABET`. */
	const COLLECT_HASH = 'zzt23';

	/** La cotation du décor : `getDaily()` n'en lit que l'identifiant. */
	const QUOTATION = 999601;

	/** Les deux niveaux d'un réseau : le réseau entier, et ses départements. */
	const LEVELS_COMMUNITY = [Reference::COMMUNITY, Reference::COMMUNITY_DEPARTMENT];

	/**
	 * La ferme semée, qui doit tomber dans une zone cotée : c'est elle qui donne à l'arrêté
	 * ses niveaux pays, région et département, sans lesquels le contrôle (b) ne comparerait rien.
	 */
	const NAME_STRUCTURE = 'zzTest ferme cotée de Response';

	/** Le Rhône : les niveaux attendus sont FR, RHA et 69. */
	const LEGAL_POSTCODE = '69003';

	private \structure\Structure $eStructureSeeded;

	/** La raison du refus, quand le semis n'a pas pu aller au bout. */
	private ?string $seedFailure = NULL;

	public function init(): void {

		$this->eStructureSeeded = new \structure\Structure();

		// Une exception qui sort de init() interrompt le fichier sans bilan : le refus se garde et
		// chaque méthode qui a besoin de la ferme le rend en échec nommé.
		try {
			$this->eStructureSeeded = $this->seedStructureInZone();
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

	}

	/**
	 * Créée comme par l'écran de démarrage, puis localisée comme par l'écran des informations
	 * légales. Aucun propriétaire : aucun compte n'en devient membre.
	 */
	private function seedStructureInZone(): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(['id'])
			->whereName(self::NAME_STRUCTURE)
			->get();

		if($eStructure->empty()) {

			$eStructure = new \structure\Structure(['type' => \structure\Structure::PRODUCER]);

			$fw = new \FailWatch();

			$eStructure->build(\structure\StructureLib::getPropertiesCreate()($eStructure), [
				'name' => self::NAME_STRUCTURE,
				'producerType' => \structure\Structure::REAL,
				'isLegal' => 0,
				'legalEmail' => 'zztest.fermecotee@example.org',
				'legalCountry' => \user\UserSetting::FR,
				'startedAt' => date('Y'),
				'organic' => \structure\Structure::NO,
				'qualities' => [],
			], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.self::NAME_STRUCTURE.' » refusée : '.json_encode($fw->get())));

			\structure\StructureLib::create($eStructure);

		}

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($eStructure['id'])
			->get();

		if($eStructure['legalPostcode'] !== self::LEGAL_POSTCODE) {

			$fw = new \FailWatch();

			$properties = \structure\StructureLib::getPropertiesLegal($eStructure);

			$eStructure->build($properties, [
				'legalName' => self::NAME_STRUCTURE,
				'legalStreet1' => '1 rue du Test',
				'legalPostcode' => self::LEGAL_POSTCODE,
				'legalCity' => 'Lyon',
				'legalCategory' => 1000,
				// Un SIRET de zéros : le contrôle n'en vérifie que la forme, et aucune entreprise ne le porte.
				'siret' => '00000000000000',
				'legalCountry' => \user\UserSetting::FR,
				'verifiedCountry' => 1,
			]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adresse de « '.self::NAME_STRUCTURE.' » refusée : '.json_encode($fw->get())));

			\structure\StructureLib::update($eStructure, $properties);

		}

		return $eStructure;

	}

	public function setUp(): void {

		Reference::model()->beginTransaction();

		$eCommunity = new \structure\Community([
			'structure' => $this->getStructureCommunity(),
			'fqn' => self::COMMUNITY_FQN,
			'quotationMinimum' => 5,
		]);

		$eFeature = new \structure\Feature([
			'structure' => $this->getStructureCommunity(),
			'hasQuotation' => TRUE,
		]);

		\structure\Community::model()->insert($eCommunity);
		\structure\Feature::model()->insert($eFeature);

		// La mémoïsation des groupes actifs est portée par le processus : sans purge, le
		// groupe semé ici resterait inconnu, ou celui d'une méthode précédente survivrait.
		ReferenceLib::forgetCommunities();

	}

	public function tearDown(): void {

		Reference::model()->rollBack();

		ReferenceLib::forgetCommunities();

	}

	private function getStructureCommunity(): \structure\Structure {
		return new \structure\Structure(['id' => self::COMMUNITY, 'type' => \structure\Structure::COMMUNITY, 'communityType' => \structure\Structure::NETWORK]);
	}

	/**
	 * La relance n'existe que pendant une collecte ouverte et demandée (décision du
	 * 16/09) : les tests qui la font partir en ouvrent une, demandée sur la ligne et non par
	 * `CollectLib::request()`, qui écrirait la demande aux adresses du décor.
	 */
	private function seedCollectRequested(): Collect {

		$eCollect = new Collect([
			'community' => $this->getStructureCommunity(),
			'name' => 'zzTest relance',
			'endsAt' => date('Y-m-d', \Clock::shift('+10 days')),
			'requestedAt' => \Clock::datetime(),
		]);

		CollectLib::create($eCollect);

		// Relue comme une route la relit : l'écriture laisse `createdAt` à l'état de `NOW()` sur
		// l'élément, que la fenêtre d'une collecte lit en date, et elle ne pose ni `cSection` ni
		// `cSector`, que la réduction du périmètre lit sans garde.
		return CollectLib::getByIdForCommunity($this->getStructureCommunity(), $eCollect['id']);

	}

	/**
	 * Une collecte ouverte et jamais demandée, celle dont la grille porte l'adresse : un envoi
	 * s'y rattache (`CollectResponseLib::answer()`), sans qu'aucune relance n'y ait cours.
	 */
	private function seedCollectOpen(): Collect {

		$eCollect = new Collect([
			'community' => $this->getStructureCommunity(),
			'name' => 'zzTest envoi',
			'endsAt' => date('Y-m-d', \Clock::shift('+10 days')),
		]);

		CollectLib::create($eCollect);

		return $eCollect;

	}

	/**
	 * La collecte ouverte d'un écran rendu hors de la base : la page publique ne rend ni grille ni
	 * étape sans elle, la vue s'arrêtant avant sur « aucun relevé en cours ».
	 */
	private function getCollectScreen(): Collect {
		return new Collect(['id' => 1, 'name' => 'zzTest collecte', 'description' => NULL, 'endsAt' => '2026-09-30', 'hash' => self::COLLECT_HASH]);
	}

	private function getCommunity(): \structure\Community {
		return new \structure\Community(['fqn' => self::COMMUNITY_FQN]);
	}

	/**
	 * Les deux tables s'écrivent en direct, faute de Lib : `Community` et `Feature` sont
	 * du décor de groupe, que le produit ne crée qu'en créant un groupe entier.
	 */
	private function seedResponse(float $price, string $identity, Invitation $eInvitation = new Invitation()): Response {

		$eResponse = new Response([
			'community' => $this->getStructureCommunity(),
			'name' => 'zzTest réponse '.$identity,
			'email' => 'zztest.'.$identity.'@example.org',
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		if($eInvitation->notEmpty()) {
			$eResponse['invitation'] = $eInvitation;
		}

		ResponseLib::create($eResponse);

		SuggestionLib::create(new Suggestion([
			'response' => $eResponse,
			'quotation' => new Quotation(['id' => self::QUOTATION]),
			'type' => Suggestion::PRIVATE,
			'price' => $price,
			'startsAt' => self::DATE,
			'endsAt' => '2020-12-31',
		]));

		return $eResponse;

	}

	/** Cinq réponses, le seuil du groupe : en dessous, rien ne se publie. */
	private function seedPanel(): void {

		$identities = ['11111111111111', '11111111111111', '22222222222222', '33333333333333', '44444444444444'];

		foreach([10.0, 11.0, 12.0, 13.0, 14.0] as $index => $price) {
			$this->seedResponse($price, $identities[$index]);
		}

	}

	/**
	 * La ferme semée qui déclare sur la même cotation : c'est elle qui fait exister les
	 * niveaux pays, région et département dans l'arrêté.
	 */
	private function seedStructure(float $price): void {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis de la ferme cotée refusé : '.$this->seedFailure);
			return;
		}

		SuggestionLib::create(new Suggestion([
			'structure' => $this->eStructureSeeded,
			'quotation' => new Quotation(['id' => self::QUOTATION]),
			'type' => Suggestion::PRIVATE,
			'price' => $price,
			'startsAt' => self::DATE,
			'endsAt' => '2020-12-31',
		]));

	}

	/**
	 * Le détail par contributeur du décor, hors des niveaux du réseau.
	 *
	 * Le **détail** et non l'agrégat : une ligne s'y écrit pour chaque contributeur quel
	 * que soit le seuil, là où `Reference` ne publie qu'à partir de cinq. Une seule ferme
	 * empruntée suffit donc à faire un témoin qui n'est pas vide — et un témoin vide ne
	 * prouverait rien, quel que soit le verdict.
	 */
	private function getDailyOutsideCommunity(): array {

		$rows = [];

		$cReferenceDaily = ReferenceDaily::model()
			->select(['structure', 'response', 'level', 'area', 'type', 'productPrice'])
			->whereDate(self::DATE)
			->whereQuotation(new Quotation(['id' => self::QUOTATION]))
			->whereLevel('NOT IN', self::LEVELS_COMMUNITY)
			->sort(['level' => SORT_ASC, 'area' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cReferenceDaily as $eReferenceDaily) {
			$rows[] = $eReferenceDaily['level'].'|'.$eReferenceDaily['area'].'|'.$eReferenceDaily['type'].'|'.$eReferenceDaily['productPrice'].
				'|s'.($eReferenceDaily['structure']->empty() ? '-' : $eReferenceDaily['structure']['id']).
				'|r'.($eReferenceDaily['response']->empty() ? '-' : $eReferenceDaily['response']['id']);
		}

		return $rows;

	}

	/** L'arrêté du décor, réduit à ce qui se compare. */
	private function getReferences(?string $level = NULL): array {

		$mReference = Reference::model()
			->select(['level', 'area', 'type', 'organic', 'productPrice', 'structures'])
			->whereDate(self::DATE)
			->whereQuotation(new Quotation(['id' => self::QUOTATION]));

		if($level === NULL) {
			$mReference->whereLevel('NOT IN', self::LEVELS_COMMUNITY);
		} else {
			$mReference->whereLevel($level);
		}

		$rows = [];

		foreach($mReference->sort(['level' => SORT_ASC, 'area' => SORT_ASC, 'organic' => SORT_ASC])->getCollection() as $eReference) {
			$rows[] = $eReference['level'].'|'.$eReference['area'].'|'.$eReference['type'].'|'.$eReference['organic'].'|'.$eReference['productPrice'].'|'.$eReference['structures'];
		}

		return $rows;

	}

	/**
	 * (a) Aucune ligne portée par une réponse ne sort de son réseau, ni dans l'agrégat, ni
	 * dans le détail, ni chez les répondants : le réseau entier, et le département du réseau
	 * que son code postal désigne.
	 */
	public function testResponsesNeverLeaveTheirCommunity(): void {

		$this->seedPanel();
		$this->seedStructure(9.0);

		ReferenceLib::computeDay(self::DATE);

		$areas = [(string)self::COMMUNITY, QuotationSetting::getCommunityArea(self::COMMUNITY, '69')];

		$this->assertEquals(0, ReferenceDaily::model()->whereDate(self::DATE)->whereResponse('!=', NULL)->whereLevel('NOT IN', self::LEVELS_COMMUNITY)->count(), 'aucun détail de réponse hors des niveaux du réseau');
		$this->assertEquals(0, ReferenceDaily::model()->whereDate(self::DATE)->whereResponse('!=', NULL)->whereArea('NOT IN', $areas)->count(), 'aucun détail de réponse hors de ses zones');
		$this->assertEquals(0, Respondent::model()->whereDate(self::DATE)->whereResponse('!=', NULL)->whereLevel('NOT IN', self::LEVELS_COMMUNITY)->count(), 'aucun répondant de réponse hors des niveaux du réseau');

		// Le plancher : cinq réponses du Rhône, une ligne chacune au réseau et une au département.
		$this->assertEquals(5, ReferenceDaily::model()->whereDate(self::DATE)->whereResponse('!=', NULL)->whereArea((string)self::COMMUNITY)->count(), 'les cinq réponses sont bien dans le détail du réseau');
		$this->assertEquals(5, ReferenceDaily::model()->whereDate(self::DATE)->whereResponse('!=', NULL)->whereArea($areas[1])->count(), 'et dans celui du département du réseau');

	}

	/**
	 * (b) La mercuriale générale ne bouge pas d'un centime quand les réponses existent.
	 *
	 * Mesuré par le résultat et non par le code : c'est ce qui rend le contrôle
	 * indépendant du filtre qu'un appelant à venir pourrait oublier.
	 */
	public function testGeneralQuotationIgnoresResponses(): void {

		$this->seedStructure(9.0);

		ReferenceLib::computeDay(self::DATE);

		$without = $this->getDailyOutsideCommunity();

		$this->seedPanel();

		ReferenceLib::computeDay(self::DATE);

		$with = $this->getDailyOutsideCommunity();

		// Le plancher d'abord : un témoin vide rendrait l'égalité qui suit vraie sans rien
		// prouver. Une ferme dans une zone cotée pose trois lignes, pays, région et
		// département.
		$this->assertEquals(3, count($without), 'le témoin porte les trois niveaux généraux de la ferme semée');

		$this->assertEquals($without, $with, 'les niveaux pays, région et département sont identiques avec et sans les réponses');
		$this->assertDiffer([], $this->getReferences(Reference::COMMUNITY), 'et les réponses ont bien publié au niveau du réseau');

	}

	/**
	 * (c) Deux réponses qui portent le même nom et la même adresse e-mail restent deux
	 * contributeurs : aucun dédoublonnage, c'est la décision du 12/09. Le SIRET, qui n'est
	 * plus demandé depuis le 14/09, ne dédoublonnait pas davantage.
	 */
	public function testSameIdentityCountsTwice(): void {

		$this->seedPanel();

		ReferenceLib::computeDay(self::DATE);

		$rows = $this->getReferences(Reference::COMMUNITY);

		$this->assertDiffer([], $rows, 'le groupe publie');

		foreach($rows as $row) {
			$this->assertEquals('5', mb_substr($row, mb_strrpos($row, '|') + 1), 'cinq contributeurs et non quatre : les deux identités semblables comptent deux fois');
		}

	}

	/**
	 * (d) Une réponse retirée ne pèse plus, et ses prix sont partis.
	 */
	public function testRemovedResponseStopsCounting(): void {

		$this->seedPanel();

		$eResponse = Response::model()->select(Response::getSelection())->whereCommunity($this->getStructureCommunity())->sort(['id' => SORT_DESC])->get();

		ResponseLib::delete($eResponse);

		$this->assertEquals(Response::INACTIVE, $eResponse['status'], 'la réponse est désactivée et non supprimée');
		$this->assertEquals(1, Response::model()->whereId($eResponse['id'])->count(), 'sa ligne reste, pour que les arrêtés déjà publiés gardent un sens');
		$this->assertEquals(0, Suggestion::model()->whereResponse($eResponse)->count(), 'ses prix sont effacés');

		ReferenceLib::computeDay(self::DATE);

		// Quatre contributeurs sur cinq : sous le seuil du groupe, plus rien ne se publie.
		$this->assertEquals([], $this->getReferences(Reference::COMMUNITY), 'le groupe retombe sous son seuil, la cotation n\'est plus publiée');

	}

	/**
	 * (e) Le lien personnel ramène sur la même ligne, même retirée, et la réactive à
	 * l'enregistrement. Sans quoi `UNIQUE ["invitation"]` refuserait la seconde, sans
	 * message.
	 */
	public function testPersonalLinkFindsBackTheSameResponse(): void {

		$eInvitation = new Invitation([
			'community' => $this->getStructureCommunity(),
			'email' => 'zztest.reponse@example.org',
		]);

		InvitationLib::create($eInvitation);

		$eResponse = $this->seedResponse(10.0, '55555555555555', $eInvitation);

		$this->assertEquals($eResponse['id'], ResponseLib::getByInvitation($eInvitation)['id'], 'le lien retrouve sa réponse');

		ResponseLib::delete($eResponse);

		$eResponseBack = ResponseLib::getByInvitation($eInvitation);

		$this->assertEquals($eResponse['id'], $eResponseBack['id'], 'retirée, elle est retrouvée quand même : c\'est ce qui évite le cul-de-sac');
		$this->assertEquals(Response::INACTIVE, $eResponseBack['status'], 'et elle est bien retirée');

		ResponseLib::activate($eResponseBack);

		$this->assertEquals(Response::ACTIVE, ResponseLib::getByInvitation($eInvitation)['status'], 'l\'enregistrement la rend aux relevés');
		$this->assertEquals(1, Response::model()->whereInvitation($eInvitation)->count(), 'une seule ligne, jamais deux');

	}

	/**
	 * (f) Une grille vide ne rend pas aux relevés une réponse retirée ; un prix, si.
	 *
	 * Le cas est atteignable sans rien forger : le lien personnel d'une réponse retirée
	 * rouvre une grille vide, puisque ses prix sont partis avec elle, et « Confirmer mes
	 * prix » la poste telle quelle.
	 */
	public function testEmptyGridDoesNotReactivate(): void {

		$eInvitation = new Invitation([
			'community' => $this->getStructureCommunity(),
			'email' => 'zztest.grille@example.org',
		]);

		InvitationLib::create($eInvitation);

		$eResponse = $this->seedResponse(10.0, '66666666666666', $eInvitation);

		ResponseLib::delete($eResponse);

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation([
				'id' => self::QUOTATION,
				'eQuotationSuggestionPrivate' => new Suggestion(),
				'eQuotationSuggestionPro' => new Suggestion(),
			]),
		]);

		$saved = ResponseLib::updatePrices(ResponseLib::getByInvitation($eInvitation), $this->seedCollectOpen(), $cQuotation, ['price' => []]);

		$this->assertEquals(0, $saved, 'aucun prix enregistré');
		$this->assertEquals(Response::INACTIVE, ResponseLib::getByInvitation($eInvitation)['status'], 'une grille vide la laisse retirée');

		$saved = ResponseLib::updatePrices(ResponseLib::getByInvitation($eInvitation), $this->seedCollectOpen(), $cQuotation, ['price' => [self::QUOTATION.'_'.Suggestion::PRIVATE => '10.50']]);

		$this->assertEquals(1, $saved, 'un prix enregistré');
		$this->assertEquals(Response::ACTIVE, ResponseLib::getByInvitation($eInvitation)['status'], 'un prix la rend aux relevés');

	}

	/**
	 * Un envoi avec un prix rattache la réponse à la collecte dont elle a ouvert l'adresse, et à
	 * elle seule, même quand une autre collecte du réseau est ouverte ; un second envoi ne double
	 * pas la ligne.
	 */
	public function testPricesAnswerTheirCollectOnly(): void {

		$eResponse = $this->seedResponse(10.0, '88888888888888');

		$eCollectSent = $this->seedCollectOpen();
		$eCollectOther = $this->seedCollectOpen();

		$getQuotations = fn() => new \Collection([
			self::QUOTATION => new Quotation([
				'id' => self::QUOTATION,
				'eQuotationSuggestionPrivate' => Suggestion::model()->select(Suggestion::getSelection())->whereResponse($eResponse)->whereType(Suggestion::PRIVATE)->get(),
				'eQuotationSuggestionPro' => new Suggestion(),
			]),
		]);

		ResponseLib::updatePrices($eResponse, $eCollectSent, $getQuotations(), ['price' => [self::QUOTATION.'_'.Suggestion::PRIVATE => '11.20']]);

		$this->assertEquals(1, CollectResponse::model()->whereCollect($eCollectSent)->whereResponse($eResponse)->count(), 'la réponse est rattachée à la collecte où elle a envoyé ses prix');
		$this->assertEquals(0, CollectResponse::model()->whereCollect($eCollectOther)->whereResponse($eResponse)->count(), 'et pas à l\'autre collecte ouverte');

		ResponseLib::updatePrices($eResponse, $eCollectSent, $getQuotations(), ['price' => [self::QUOTATION.'_'.Suggestion::PRIVATE => '11.40']]);

		$this->assertEquals(1, CollectResponse::model()->whereCollect($eCollectSent)->whereResponse($eResponse)->count(), 'un second envoi garde une seule ligne');

	}

	/**
	 * (f bis) Une grille dont un prix est refusé n'écrit aucun des autres.
	 *
	 * Sans quoi l'écran afficherait l'erreur sous le champ fautif pendant que le prix
	 * voisin est déjà en base, et sur une réponse retirée ce prix y resterait sans
	 * compter nulle part.
	 */
	public function testMixedGridWritesNothing(): void {

		$eResponse = $this->seedResponse(10.0, '77777777777777');

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation([
				'id' => self::QUOTATION,
				'eQuotationSuggestionPrivate' => Suggestion::model()->select(Suggestion::getSelection())->whereResponse($eResponse)->get(),
				'eQuotationSuggestionPro' => new Suggestion(),
			]),
		]);

		$fw = new \FailWatch();

		try {
			ResponseLib::updatePrices($eResponse, $this->seedCollectOpen(), $cQuotation, ['price' => [
				self::QUOTATION.'_'.Suggestion::PRIVATE => '6.10',
				self::QUOTATION.'_'.Suggestion::PRO => '-5',
			]]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->ko(), 'le prix négatif est refusé');
		$this->assertEquals(
			[10.0],
			Suggestion::model()->select(['price'])->whereResponse($eResponse)->getColumn('price'),
			'le prix d\'origine est intact, 6,10 n\'est pas écrit'
		);

	}

	/**
	 * (f quaterdecies) Un prix refusé se nomme d'après son champ, `price[<cotation>_<circuit>]`, le
	 * data-wrapper que la grille pose sur chaque prix : c'est cette paire qui place le message
	 * sous le champ et qui rouvre son rang replié. Le message nomme la cotation, que la
	 * vérification de la grille pose donc sur l'élément.
	 */
	public function testRefusedPriceNamesItsField(): void {

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION, 'name' => 'zzTest <Betterave>']),
		]);

		$fw = new \FailWatch();
		ResponseLib::checkPrices(new \structure\Community(), $cQuotation, new Response(), ['price' => [self::QUOTATION.'_'.Suggestion::PRIVATE => '99999']]);

		$fails = $fw->format();

		$this->assertEquals('Suggestion::price.check', $fails[0][0] ?? NULL, 'le prix hors bornes est refusé');
		$this->assertEquals('price['.self::QUOTATION.'_'.Suggestion::PRIVATE.']', $fails[0][2] ?? NULL, 'le refus vise le champ du prix');
		$this->assertTrue(str_contains($fails[0][1] ?? '', 'zzTest &lt;Betterave&gt;'), 'le message nomme la cotation, échappée');

	}

	/**
	 * (f ter) Un POST forgé, `price` en chaîne ou en tableau de tableaux, est ignoré sans
	 * avertissement : la grille est vide, et refusée comme telle.
	 */
	public function testForgedPricesAreIgnored(): void {

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION]),
		]);

		// « Sans avertissement » se vérifie : le chemin d'avant la correction rendait lui
		// aussi une grille vide, mais au prix d'un avertissement PHP, que le lanceur de
		// tests laisse passer. Levé en exception, il fait échouer la méthode.
		set_error_handler(function(int $severity, string $message, string $file, int $line): bool {
			throw new \ErrorException($message, 0, $severity, $file, $line);
		});

		try {

			$fwString = new \FailWatch();
			ResponseLib::checkPrices(new \structure\Community(), $cQuotation, new Response(), ['price' => 'abc']);
			$this->assertTrue($fwString->has('Response::prices.minimum'), '`price` en chaîne : grille vide');

			$fwArray = new \FailWatch();
			ResponseLib::checkPrices(new \structure\Community(), $cQuotation, new Response(), ['price' => [self::QUOTATION.'_'.Suggestion::PRIVATE => ['3']]]);
			$this->assertTrue($fwArray->has('Response::prices.minimum'), 'une valeur en tableau : grille vide');

		} finally {
			restore_error_handler();
		}

	}

	/**
	 * (f quater) Une ferme en conversion s'enregistre, rangée avec le bio.
	 *
	 * L'étape 2 propose les trois modes de production d'une ferme, et la réponse n'en
	 * garde que deux : sans correspondance, `conversion` levait `Response::organic.check`,
	 * un fail sans message, et « Envoyer mes prix » restait sans effet visible.
	 */
	public function testConversionCountsAsOrganic(): void {

		$eResponse = new Response([
			'community' => $this->getStructureCommunity(),
		]);

		$fw = new \FailWatch();

		ResponseLib::createIdentity($eResponse, [
			'name' => 'zzTest conversion',
			'email' => 'zztest.conversion@example.org',
			'legalCountry' => \user\UserSetting::FR,
			'legalPostcode' => '69003',
			'organic' => \structure\Structure::CONVERSION,
			'consent' => 1,
		]);

		$this->assertTrue($fw->ok(), 'la conversion ne lève aucun fail');
		$this->assertEquals(Response::YES, Response::model()->select(['organic'])->whereId($eResponse['id'])->get()['organic'], 'et elle est enregistrée avec le bio');

	}

	/**
	 * (f octies) Sans le consentement, rien n'est enregistré.
	 *
	 * La case ne parle que du réseau, et c'est le seul consentement que donne une réponse
	 * sans compte : le formulaire la rend, l'action l'exige, un POST qui l'omet est refusé.
	 */
	public function testConsentIsRequired(): void {

		$eResponse = new Response([
			'community' => $this->getStructureCommunity(),
		]);

		$input = [
			'name' => 'zzTest consentement',
			'email' => 'zztest.consentement@example.org',
			'legalCountry' => \user\UserSetting::FR,
			'legalPostcode' => '69003',
			'organic' => \structure\Structure::NO,
		];

		try {
			ResponseLib::createIdentity($eResponse, $input);
			$refused = FALSE;
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'sans la case, l\'identité est refusée');
		$this->assertEquals(0, Response::model()->whereName('zzTest consentement')->count(), 'et aucune réponse n\'est écrite');

		$fw = new \FailWatch();

		ResponseLib::createIdentity($eResponse, $input + ['consent' => 1]);

		$this->assertTrue($fw->ok(), 'cochée, elle passe');
		$this->assertEquals(1, Response::model()->whereName('zzTest consentement')->count(), 'et la réponse est écrite');

	}

	/**
	 * (f nonies) Chaque confirmation date la réponse, même déjà active.
	 *
	 * « Dernière réponse » dans l'onglet Répondants et « Vos prix du … » sur le lien
	 * personnel lisent cette date : elle ne bougeait qu'au retour d'une réponse retirée.
	 */
	public function testConfirmationDatesTheResponse(): void {

		$eResponse = $this->seedResponse(10.0, '77777777777777');

		Response::model()->update($eResponse, ['updatedAt' => '2020-01-01 00:00:00']);

		ResponseLib::activate($eResponse);

		$updatedAt = Response::model()->select(['updatedAt'])->whereId($eResponse['id'])->get()['updatedAt'];

		$this->assertEquals(date('Y-m-d'), mb_substr($updatedAt, 0, 10), 'la réponse active porte la date du jour');

	}

	/**
	 * (f decies) Une ferme belge garde son pays, et l'onglet Répondants ne lui invente pas
	 * de département.
	 *
	 * La Belgique est un pays des relevés (`QuotationSetting::COUNTRIES`) : le tunnel accepte
	 * la réponse. Sans son pays, le code postal 5000 de Namur se lisait comme celui de la
	 * Manche, et la colonne « Dépt. » affichait 50.
	 */
	public function testForeignResponseHasNoDepartment(): void {

		$responses = [
			'zzTest belge' => [\user\UserSetting::BE, '5000', NULL],
			'zzTest française' => [\user\UserSetting::FR, '69003', '69'],
		];

		foreach($responses as $name => [$country, $postcode, ]) {

			ResponseLib::createIdentity(new Response(['community' => $this->getStructureCommunity()]), [
				'name' => $name,
				'email' => 'zztest.pays@example.org',
				'legalCountry' => $country,
				'legalPostcode' => $postcode,
				'organic' => \structure\Structure::NO,
				'consent' => 1,
			]);

		}

		$expected = [];

		foreach($responses as $name => [$country, , $department]) {
			$expected[$name] = [$country, $department];
		}

		$read = [];

		foreach(ResponseLib::getByCommunity($this->getStructureCommunity()) as $eResponse) {
			$read[$eResponse['name']] = [$eResponse['legalCountry']['id'], $eResponse['department']];
		}

		ksort($expected);
		ksort($read);

		$this->assertEquals($expected, $read, 'chaque réponse garde son pays, et la belge n\'a pas de département');

	}

	/**
	 * (f undecies) L'onglet Répondants lit chaque réponse une fois, à la clé de son id, avec
	 * ses prix ouverts, et l'enchaînement de la page va jusqu'aux comptes.
	 *
	 * Le compte des prix s'écrit par id : sur une collection indexée par position, chaque
	 * réponse qui avait un prix ajoutait un élément sans id, et `getPendingByCommunity()`
	 * levait dessus. L'onglet tombait en 500 dès la première réponse avec un prix.
	 */
	public function testRespondentsTabReadsEachResponseOnce(): void {

		$eStructureCommunity = $this->getStructureCommunity();
		$expected = [];

		foreach(['88888888888811' => 2, '88888888888812' => 1, '88888888888813' => 0] as $identity => $prices) {

			$eResponse = new Response([
				'community' => $eStructureCommunity,
				'name' => 'zzTest répondant '.$identity,
				'email' => 'zztest.'.$identity.'@example.org',
				'legalPostcode' => '69003',
				'organic' => Response::NO,
			]);

			ResponseLib::create($eResponse);

			foreach(array_slice([Suggestion::PRIVATE, Suggestion::PRO], 0, $prices) as $type) {

				SuggestionLib::create(new Suggestion([
					'response' => $eResponse,
					'quotation' => new Quotation(['id' => self::QUOTATION]),
					'type' => $type,
					'price' => 3.0,
					'startsAt' => date('Y-m-d'),
					'endsAt' => SuggestionLib::getValidUntil(),
				]));

			}

			$expected[$eResponse['id']] = [$eResponse['id'], $prices];

		}

		// L'enchaînement de `page/community.p.php`, dans son ordre.
		$cMember = CommunityLib::getMembers($eStructureCommunity);
		$cResponse = ResponseLib::getByCommunity($eStructureCommunity);

		$read = [];

		// Sous garde : l'élément fantôme que le test doit savoir trouver n'a pas d'id.
		foreach($cResponse as $key => $eResponse) {
			$read[$key] = [$eResponse['id'] ?? NULL, $eResponse['prices']];
		}

		ksort($expected);
		ksort($read);

		if($this->assertEquals($expected, $read, 'une entrée par réponse, à la clé de son id, avec ses prix ouverts') === FALSE) {
			return;
		}

		$cInvitationPending = InvitationLib::getPendingByCommunity($eStructureCommunity, $cResponse);

		CollectLib::addAnswers(new Collect(), $cMember, $cResponse);

		$counts = CommunityLib::getRespondentCounts($eStructureCommunity, new Collect(), $cMember, $cResponse, $cInvitationPending);

		$this->assertEquals(['answered' => 2, 'pending' => 1, 'total' => 3], array_intersect_key($counts, ['answered' => TRUE, 'pending' => TRUE, 'total' => TRUE]), 'deux réponses ont répondu, celle sans prix ouvert est à relancer');

	}

	/**
	 * Une réponse du décor avec un prix déclaré au 1er janvier, et les cotations que sa grille
	 * rend.
	 *
	 * `ResponseLib::getQuotations()` lit les cotations de base de saison ce mois-ci, et c'est
	 * elle qui choisit ce que la grille reprend. La première qu'elle rend porte le prix ; une
	 * cotation de saison se pose dans la transaction quand la base n'en porte aucune
	 * (`QuotationBaseFixture`).
	 */
	private function seedDeclaredPrice(string $identity, string $endsAt, string $updatedAt): array {

		$eResponse = new Response([
			'community' => $this->getStructureCommunity(),
			'name' => 'zzTest reprise '.$identity,
			'email' => 'zztest.'.$identity.'@example.org',
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponse);

		$this->getQuotationBaseInSeason((int)\Clock::format('n'));

		$eQuotation = ResponseLib::getQuotations($this->getStructureCommunity(), $eResponse)->first();

		SuggestionLib::create(new Suggestion([
			'response' => $eResponse,
			'quotation' => $eQuotation,
			'type' => Suggestion::PRIVATE,
			'price' => 4.2,
			'startsAt' => '2026-01-01',
			'endsAt' => $endsAt,
			'updatedAt' => $updatedAt,
		]));

		return [$eResponse, ResponseLib::getQuotations($this->getStructureCommunity(), $eResponse), $eQuotation['id'].'_'.Suggestion::PRIVATE];

	}

	/**
	 * (f quinquies) Un prix que la ferme a vidé ne revient pas dans sa grille, et ne compte
	 * pas dans « Vos N prix ».
	 *
	 * `close()` borne la ligne à la veille au lieu de la supprimer : reprise telle quelle,
	 * elle revenait pré-remplie.
	 */
	public function testEmptiedPriceDoesNotComeBack(): void {

		[$eResponse, $cQuotation, $key] = $this->seedDeclaredPrice('88888888888801', '2099-12-31', '2026-01-01 10:00:00');

		$this->assertEquals([$key => 4.2], ResponseLib::getPrices($cQuotation), 'le prix déclaré est repris');

		ResponseLib::updatePrices($eResponse, $this->seedCollectOpen(), $cQuotation, ['price' => []]);

		$this->assertEquals([], ResponseLib::getPrices(ResponseLib::getQuotations($this->getStructureCommunity(), $eResponse)), 'vidé, il ne revient pas dans la grille, ni dans « Vos N prix »');

	}

	/**
	 * (f sexies) Un prix vidé ne se recrée pas au « Confirmer » suivant, qui poste la grille
	 * telle qu'elle est rendue.
	 */
	public function testEmptiedPriceIsNotRecreated(): void {

		[$eResponse, $cQuotation] = $this->seedDeclaredPrice('88888888888802', '2099-12-31', '2026-01-01 10:00:00');

		ResponseLib::updatePrices($eResponse, $this->seedCollectOpen(), $cQuotation, ['price' => []]);

		$cQuotationAgain = ResponseLib::getQuotations($this->getStructureCommunity(), $eResponse);
		$saved = ResponseLib::updatePrices($eResponse, $this->seedCollectOpen(), $cQuotationAgain, ['price' => array_map(fn(float $price) => (string)$price, ResponseLib::getPrices($cQuotationAgain))]);

		$this->assertEquals(0, $saved, 'le second « Confirmer » n\'écrit rien');
		$this->assertEquals(0, Suggestion::model()->whereResponse($eResponse)->whereEndsAt('>=', date('Y-m-d'))->count(), 'aucun prix ouvert');

	}

	/**
	 * (f septies) Un prix périmé de lui-même revient pré-rempli : la ferme relancée parce que
	 * ses prix ont expiré doit les retrouver pour les corriger.
	 */
	public function testExpiredPriceComesBack(): void {

		[, $cQuotation, $key] = $this->seedDeclaredPrice('88888888888803', '2026-03-01', '2026-01-01 10:00:00');

		$this->assertEquals([$key => 4.2], ResponseLib::getPrices($cQuotation), 'le prix expiré est repris dans la grille');

	}

	/**
	 * (f duodecies) Un prix périmé que la ferme reconfirme reste périmé sur la période où il
	 * l'était, et un prix périmé qu'elle vide aussi.
	 *
	 * La grille reprend la dernière ligne même périmée ((f septies)), et « Confirmer » la clôt :
	 * clore à la veille sans regarder son échéance la prolongeait de mars à septembre, et les
	 * arrêtés de J-2 et J-1 comptaient ce vieux prix comme un prix frais.
	 */
	public function testReconfirmedExpiredPriceStaysExpired(): void {

		foreach(['88888888888804' => '5', '88888888888805' => ''] as $identity => $price) {

			[$eResponse, $cQuotation, $key] = $this->seedDeclaredPrice($identity, '2026-03-01', '2026-01-01 10:00:00');

			$eSuggestionExpired = Suggestion::model()->select(['id'])->whereResponse($eResponse)->get();

			ResponseLib::updatePrices($eResponse, $this->seedCollectOpen(), $cQuotation, ['price' => ($price === '') ? [] : [$key => $price]]);

			$gesture = ($price === '') ? 'vidé' : 'reconfirmé';

			$this->assertEquals('2026-03-01', Suggestion::model()->select(['endsAt'])->whereId($eSuggestionExpired['id'])->get()['endsAt'], $gesture.', le prix périmé garde son échéance');

			$valid = [];

			foreach([ReferenceLib::getCurrentDate(), '2026-06-01'] as $date) {
				$valid[$date] = Suggestion::model()->whereId($eSuggestionExpired['id'])->whereStartsAt('<=', $date)->whereEndsAt('>=', $date)->count();
			}

			$this->assertEquals([ReferenceLib::getCurrentDate() => 0, '2026-06-01' => 0], $valid, $gesture.', il ne vaut ni à la date de l\'arrêté ni entre son échéance et aujourd\'hui');

			$this->assertEquals(($price === '') ? [] : [$key => 5.0], ResponseLib::getPrices(ResponseLib::getQuotations($this->getStructureCommunity(), $eResponse)), $gesture.', la grille reprend ce qui a été confirmé et rien d\'autre');

		}

	}

	/**
	 * (f terdecies) Tout vider date la réponse, et la laisse « sans réponse ».
	 *
	 * « Dernière réponse » dit quand la ferme a agi : un retrait complet en est un. Le statut,
	 * lui, ne change pas, et zéro prix ouvert la compte parmi les réponses à relancer.
	 */
	public function testEmptyingEverythingDatesTheResponse(): void {

		[$eResponse, $cQuotation] = $this->seedDeclaredPrice('88888888888806', '2099-12-31', '2026-01-01 10:00:00');

		Response::model()->update($eResponse, ['updatedAt' => '2020-01-01 00:00:00']);

		$saved = ResponseLib::updatePrices($eResponse, $this->seedCollectOpen(), $cQuotation, ['price' => []]);

		$eResponseRead = Response::model()->select(['status', 'updatedAt'])->whereId($eResponse['id'])->get();

		$this->assertEquals(0, $saved, 'aucun prix enregistré');
		$this->assertEquals([Response::ACTIVE, date('Y-m-d')], [$eResponseRead['status'], mb_substr($eResponseRead['updatedAt'], 0, 10)], 'la réponse porte la date du retrait, et reste active');

		$cResponse = ResponseLib::getByCommunity($this->getStructureCommunity());

		CollectLib::addAnswers(new Collect(), new \Collection(), $cResponse);

		$counts = CommunityLib::getRespondentCounts($this->getStructureCommunity(), new Collect(), new \Collection(), $cResponse, new \Collection());

		$this->assertEquals([0, 1], [$counts['answered'], $counts['pending']], 'et elle est comptée sans réponse');

	}

	/**
	 * (g) Sans réglage, l'étape 1 refuse une grille vide et accepte un seul prix : c'est le
	 * défaut du schéma, et le comportement d'avant le réglage.
	 */
	public function testPricesRefuseEmptyGrid(): void {

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION]),
		]);

		$fwEmpty = new \FailWatch();
		ResponseLib::checkPrices(new \structure\Community(), $cQuotation, new Response(), ['price' => [self::QUOTATION.'_'.Suggestion::PRIVATE => '']]);
		$this->assertTrue($fwEmpty->has('Response::prices.minimum'), 'une grille vide est refusée');
		$this->assertEquals(s("Renseignez au moins un prix pour continuer."), $this->getMessage($fwEmpty), 'au singulier');

		$fwOne = new \FailWatch();
		ResponseLib::checkPrices(new \structure\Community(), $cQuotation, new Response(), ['price' => [self::QUOTATION.'_'.Suggestion::PRIVATE => '10.50']]);
		$this->assertTrue($fwOne->ok(), 'un seul prix suffit');

	}

	/**
	 * (g bis) Le nombre minimal se règle par réseau, et le refus le cite ; plafonné par la
	 * grille, il ne ferme jamais la page à qui renseigne tout ce qu'elle propose.
	 */
	public function testPricesMinimumFollowsTheNetwork(): void {

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION]),
			self::QUOTATION + 1 => new Quotation(['id' => self::QUOTATION + 1]),
		]);

		$prices = fn(int $count) => ['price' => array_slice([
			self::QUOTATION.'_'.Suggestion::PRIVATE => '10.50',
			self::QUOTATION.'_'.Suggestion::PRO => '8.00',
			(self::QUOTATION + 1).'_'.Suggestion::PRIVATE => '3.20',
			(self::QUOTATION + 1).'_'.Suggestion::PRO => '2.40',
		], 0, $count, TRUE)];

		$eCommunity = new \structure\Community(['id' => 1, 'quotationResponseMinimum' => 3]);

		$fwTwo = new \FailWatch();
		ResponseLib::checkPrices($eCommunity, $cQuotation, new Response(), $prices(2));
		$this->assertTrue($fwTwo->has('Response::prices.minimum'), 'deux prix pour un minimum de trois : refusé');
		$this->assertEquals(s("Renseignez au moins {value} prix pour continuer.", 3), $this->getMessage($fwTwo), 'et le refus cite le nombre');

		$fwThree = new \FailWatch();
		ResponseLib::checkPrices($eCommunity, $cQuotation, new Response(), $prices(3));
		$this->assertTrue($fwThree->ok(), 'trois prix passent');

		$eCommunity['quotationResponseMinimum'] = 50;

		$fwAll = new \FailWatch();
		ResponseLib::checkPrices($eCommunity, $cQuotation, new Response(), $prices(4));
		$this->assertTrue($fwAll->ok(), 'un minimum de cinquante sur une grille de quatre cases : les quatre suffisent');

		$fwThreeOfFour = new \FailWatch();
		ResponseLib::checkPrices($eCommunity, $cQuotation, new Response(), $prices(3));
		$this->assertEquals(s("Renseignez au moins {value} prix pour continuer.", 4), $this->getMessage($fwThreeOfFour), 'et trois sont refusés, le refus citant le plafond');

	}

	/**
	 * (g bis 2) Le plafond de la grille ne descend jamais le minimum sous un prix.
	 *
	 * Une grille sans cotation plafonne le minimum à zéro, et zéro prix passerait alors :
	 * l'étape 2 enregistrerait une réponse vide. C'est le seul cas où le plancher décide.
	 */
	public function testPricesMinimumHasAFloor(): void {

		$fw = new \FailWatch();
		ResponseLib::checkPrices(new \structure\Community(['id' => 1, 'quotationResponseMinimum' => 3]), new \Collection(), new Response(), ['price' => []]);

		$this->assertTrue($fw->has('Response::prices.minimum'), 'une grille sans cotation refuse zéro prix');
		$this->assertEquals(s("Renseignez au moins un prix pour continuer."), $this->getMessage($fw), 'et demande un prix');

	}

	/**
	 * (g bis 3) Une réponse connue suit le même minimum, sauf à zéro prix : vider toute sa
	 * grille est la façon de se retirer des relevés.
	 */
	public function testKnownResponseFollowsTheMinimum(): void {

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION]),
			self::QUOTATION + 1 => new Quotation(['id' => self::QUOTATION + 1]),
		]);

		$eCommunity = new \structure\Community(['id' => 1, 'quotationResponseMinimum' => 3]);
		$eResponse = new Response(['id' => 1]);

		$fwTwo = new \FailWatch();
		ResponseLib::checkPrices($eCommunity, $cQuotation, $eResponse, ['price' => [
			self::QUOTATION.'_'.Suggestion::PRIVATE => '10.50',
			self::QUOTATION.'_'.Suggestion::PRO => '8.00',
		]]);
		$this->assertTrue($fwTwo->has('Response::prices.minimumOrEmpty'), 'deux prix pour un minimum de trois : refusé, même sur une réponse connue');
		$this->assertEquals(s("Renseignez au moins {value} prix, ou videz toute la grille pour retirer vos prix des relevés.", 3), $this->getMessage($fwTwo), 'et le refus dit les deux issues d\'une réponse connue, sans étape suivante à promettre');

		$fwNone = new \FailWatch();
		ResponseLib::checkPrices($eCommunity, $cQuotation, $eResponse, ['price' => [
			self::QUOTATION.'_'.Suggestion::PRIVATE => '',
		]]);
		$this->assertTrue($fwNone->ok(), 'zéro prix sur une réponse connue : le retrait passe');

		$fwNew = new \FailWatch();
		ResponseLib::checkPrices($eCommunity, $cQuotation, new Response(), ['price' => [
			self::QUOTATION.'_'.Suggestion::PRIVATE => '',
		]]);
		$this->assertTrue($fwNew->has('Response::prices.minimum'), 'et zéro prix sur une réponse neuve reste refusé, avec le message de l\'étape à franchir');

	}

	/**
	 * (g ter) Le réglage passe par `build()` depuis l'écran des réglages, dans ses bornes.
	 */
	public function testPricesMinimumSetting(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		CommunityLib::updateSettings($eStructureCommunity, ['quotationMinimum' => 5, 'quotationResponseMinimum' => '3']);

		$this->assertEquals(3, \structure\CommunityLib::getByStructure($eStructureCommunity)['quotationResponseMinimum'], 'le réglage est enregistré');

		foreach(['0', '51'] as $value) {

			$fw = new \FailWatch();

			try {
				CommunityLib::updateSettings($eStructureCommunity, ['quotationMinimum' => 5, 'quotationResponseMinimum' => $value]);
			} catch(\FailAction) {
			}

			$this->assertTrue($fw->has('Community::quotationResponseMinimum.check'), $value.' est hors des bornes du schéma');

		}

		$this->assertEquals(3, \structure\CommunityLib::getByStructure($eStructureCommunity)['quotationResponseMinimum'], 'et rien n\'est écrit');

	}

	/**
	 * (g quater) L'étape 2 d'un réseau ne demande pas de SIRET, et exige l'adresse e-mail et
	 * le code postal, refusés dans le même envoi.
	 */
	public function testNetworkIdentity(): void {

		$input = [
			'name' => 'zzTest identité',
			'legalCountry' => \user\UserSetting::FR,
			'organic' => \structure\Structure::NO,
			'consent' => 1,
		];

		$fw = new \FailWatch();

		try {
			ResponseLib::createIdentity(new Response(['community' => $this->getStructureCommunity()]), $input + ['email' => '', 'legalPostcode' => '']);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Response::email.check') and $fw->has('Response::legalPostcode.check'), 'sans adresse ni code postal, les deux refus arrivent ensemble');
		$this->assertFalse($fw->has('Contribute::siret.empty') or $fw->has('Structure::siret.empty'), 'et aucun SIRET n\'est réclamé');

		$fwBadEmail = new \FailWatch();

		try {
			ResponseLib::createIdentity(new Response(['community' => $this->getStructureCommunity()]), $input + ['email' => 'pas une adresse', 'legalPostcode' => '69003']);
		} catch(\FailAction) {
		}

		$this->assertTrue($fwBadEmail->has('Response::email.check'), 'une adresse mal formée est refusée');

		$fwOk = new \FailWatch();

		$eResponse = new Response(['community' => $this->getStructureCommunity()]);
		ResponseLib::createIdentity($eResponse, $input + ['email' => 'zztest.identite@example.org', 'legalPostcode' => '69003', 'siret' => '12345']);

		$this->assertTrue($fwOk->ok(), 'un SIRET posté, même faux, n\'est pas refusé');
		$this->assertFalse(Response::model()->hasProperty('siret'), 'et la réponse n\'a pas de colonne pour le garder');
		$this->assertEquals(
			['zztest.identite@example.org', '69003'],
			array_values(Response::model()->select(['email', 'legalPostcode'])->whereId($eResponse['id'])->get()->getArrayCopy()),
			'l\'adresse et le code postal sont enregistrés'
		);

	}

	/**
	 * (g quinquies) Le tunnel public exige toujours le SIRET, avec la clé de la mercuriale :
	 * `Structure::siret.empty` parle du module de vente.
	 */
	public function testPublicTunnelSiretMessage(): void {

		$fw = new \FailWatch();

		ContributeLib::checkStructure([
			'name' => 'zzTest tunnel',
			'legalCountry' => \user\UserSetting::FR,
			'legalPostcode' => '69003',
			'organic' => \structure\Structure::NO,
		]);

		$this->assertTrue($fw->has('Contribute::siret.empty'), 'sans SIRET, le tunnel public refuse');
		$this->assertFalse($fw->has('Structure::siret.empty'), 'avec sa propre clé et non celle du module de vente');
		$this->assertEquals(s("Un numéro SIRET à 14 chiffres est nécessaire pour renseigner vos prix."), $this->getMessage($fw), 'et un message qui parle des relevés de prix');

		// Le contrôle du numéro est celui du module, repris et non recopié.
		$fwMalformed = new \FailWatch();

		ContributeLib::checkStructure([
			'name' => 'zzTest tunnel',
			'legalCountry' => \user\UserSetting::FR,
			'siret' => '123',
			'legalPostcode' => '69003',
			'organic' => \structure\Structure::NO,
		]);

		$this->assertTrue($fwMalformed->has('Structure::siret.check'), 'un SIRET mal formé est refusé par le contrôle du module');
		$this->assertFalse($fwMalformed->has('Contribute::siret.empty'), 'et n\'est pas pris pour un SIRET absent');

	}

	/**
	 * (g quinquies ter) Hors de France, l'étape du module efface le SIRET posté, et la reprise
	 * doit rendre cet effacement : sinon `completeStructure()` l'écrirait sur la ferme. La
	 * Belgique est un pays couvert, le refus du pays ne masque donc rien.
	 */
	public function testPublicTunnelErasesForeignSiret(): void {

		$eCountry = \user\Country::model()
			->select(['id'])
			->whereCode('BE')
			->get();

		if($eCountry->empty() or QuotationSetting::getAreas('BE', '1000') === []) {
			$this->assertFail('la Belgique doit exister et rester couverte, le contrôle n\'éprouverait pas l\'effacement');
			return;
		}

		$fw = new \FailWatch();

		$structure = ContributeLib::checkStructure([
			'name' => 'zzTest tunnel',
			'legalCountry' => $eCountry['id'],
			'siret' => '12345678901234',
			'legalPostcode' => '1000',
			'organic' => \structure\Structure::NO,
		]);

		$this->assertTrue($fw->ok(), 'hors de France, un SIRET posté n\'est pas refusé');
		$this->assertEquals(NULL, $structure['siret'], 'et il est effacé, comme le module l\'efface : la reprise doit propager la valeur de l\'étape `empty`');

	}

	/**
	 * (g quinquies bis) Un pays sans zone de cotation est refusé sous le champ pays, sur les
	 * deux tunnels, et le refus ne parle pas du code postal.
	 */
	public function testUncoveredCountryIsRefusedOnTheCountry(): void {

		$eCountry = \user\Country::model()
			->select(['id', 'code'])
			->whereCode('DE')
			->get();

		if($eCountry->empty() or QuotationSetting::getAreas('DE', '10115') !== []) {
			$this->assertFail('l\'Allemagne doit exister et rester hors des zones de cotation, le contrôle ne refuserait rien');
			return;
		}

		$input = [
			'name' => 'zzTest pays',
			'legalCountry' => $eCountry['id'],
			'legalPostcode' => '10115',
			'organic' => \structure\Structure::NO,
		];

		foreach([
			'tunnel public' => ['name', 'legalCountry', 'siret', 'legalPostcode'],
			'page d\'un réseau' => ['name', 'legalCountry', 'legalPostcode'],
		] as $tunnel => $properties) {

			$fw = new \FailWatch();

			ContributeLib::checkStructure($input, $properties);

			$refusals = array_map(fn(array $fail) => [$fail[0], $fail[2]], $fw->format());

			$this->assertEquals([['Contribute::legalCountry.covered', 'legalCountry']], $refusals, $tunnel.' : un seul refus, sous le champ pays (sans SIRET réclamé hors de France)');
			$this->assertEquals(s("Les relevés de prix ne couvrent pas ce pays."), $this->getMessage($fw), $tunnel.' : le message parle du pays');

		}

	}

	/**
	 * (g sexies) La grille d'un réseau porte les bornes de l'avertissement de saisie sur
	 * chaque cotation, comme le tunnel public.
	 *
	 * La cellule les lit sans garde (`ContributeUi::getPrices()`) : sans elles, la page de
	 * saisie levait une notice par cellule.
	 */
	public function testQuotationsCarryGuards(): void {

		$this->getQuotationBaseInSeason((int)\Clock::format('n'));

		$cQuotation = ResponseLib::getQuotations($this->getStructureCommunity(), new Response());

		$missing = [];

		foreach($cQuotation as $eQuotation) {
			if($eQuotation->offsetExists('guardPrivate') === FALSE or $eQuotation->offsetExists('guardPro') === FALSE) {
				$missing[] = $eQuotation['id'];
			}
		}

		$this->assertEquals([], $missing, 'chacune des '.$cQuotation->count().' cotations porte ses deux bornes');

	}

	/**
	 * (g septies) Le message de confirmation dit le réseau, le nombre de prix et donne le lien
	 * de modification.
	 */
	public function testResponseMail(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);
		$url = ResponseUi::urlResponse($this->getCommunity(), 'zztesttoken');
		$eCollect = new Collect(['id' => NULL, 'name' => 'zzTest collecte']);

		[$subject, , $html] = new MailUi()->getResponseMail($eStructureCommunity, $eCollect, 12, $url, TRUE);

		$this->assertTrue(str_contains($subject, 'zzTest réseau'), 'l\'objet nomme le réseau');
		$this->assertTrue(str_contains($html, p("Votre prix est envoyé à {community}", "Vos {value} prix sont envoyés à {community}", 12, ['community' => 'zzTest réseau'])), 'le corps dit le nombre de prix');
		$this->assertTrue(str_contains($html, 'href="'.$url.'"'), 'et le bouton mène au lien de modification');

		[, , $html] = new MailUi()->getResponseMail($eStructureCommunity, $eCollect, 0, $url, TRUE);

		$this->assertTrue(str_contains($html, s("Vos prix sont retirés des relevés de {community}", ['community' => 'zzTest réseau'])), 'à zéro, le message dit le retrait');
		$this->assertTrue(str_contains($html, s("Vos prix ne compteront pas dans le prochain relevé de prix de {community}.", ['community' => 'zzTest réseau'])), 'et son corps nomme ce qui ne comptera pas');

	}

	/**
	 * (g octies) Les prix en attente passent par la session du cadriciel, un réseau à la fois.
	 */
	public function testPendingPricesRoundTrip(): void {

		$eStructureCommunity = $this->getStructureCommunity();
		$eStructureOther = new \structure\Structure(['id' => self::COMMUNITY + 1]);

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION]),
		]);

		ResponseLib::setPending($eStructureCommunity, $cQuotation, ['price' => [
			self::QUOTATION.'_'.Suggestion::PRIVATE => '10.50',
			'999999_private' => '3',
		]]);

		$this->assertEquals([self::QUOTATION.'_'.Suggestion::PRIVATE => '10.50'], ResponseLib::getPending($eStructureCommunity), 'le prix proposé est gardé, la clé inventée non');
		$this->assertEquals([], ResponseLib::getPending($eStructureOther), 'un autre réseau n\'en voit rien');

		ResponseLib::clearPending($eStructureCommunity);

		$this->assertEquals([], ResponseLib::getPending($eStructureCommunity), 'vidés après l\'envoi');

	}

	/**
	 * (g nonies) Les prix saisis avant « Se connecter » survivent à la connexion d'un anonyme.
	 *
	 * Rien dans la mercuriale ne les protège : la conservation repose sur le `try` de
	 * `ConnectionLib::doLogIn()`, qui ne déconnecte, donc ne vide la session, que si une
	 * session utilisateur existe. Ce test rend visible ce contrat, dont la page dépend sans
	 * le posséder, et la contre-épreuve prouve qu'il sait échouer.
	 *
	 * L'utilisateur est jetable et créé par `UserLib::create()`. Le ROLLBACK de `tearDown()`,
	 * qui tourne aussi quand le test échoue, le retire avec ses journaux de connexion.
	 *
	 * La session ne se touche que par `SessionLib` (`SessionAccessSentinel`) : les clés que
	 * la connexion pose sont relevées avant et rendues ou retirées après. La contre-épreuve
	 * vide la session du processus de test, qui n'en porte pas d'autre en CLI.
	 */
	public function testLogInKeepsAnonymousPendingPrices(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$cQuotation = new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION]),
		]);

		$pending = [self::QUOTATION.'_'.Suggestion::PRIVATE => '10.50'];

		$keys = ['user', 'userLoggedAt', 'userDeletedAt'];
		$session = [];

		foreach($keys as $key) {
			if(\session\SessionLib::exists($key)) {
				$session[$key] = \session\SessionLib::get($key);
			}
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Connexion',
			'email' => 'zztest.connexion.saisie@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE,
		]);

		try {

			$fw = new \FailWatch();

			\user\UserLib::create($eUser);

			$fw->validate(onKo: fn() => throw new \Exception('utilisateur jetable refusé : '.implode(', ', array_column($fw->format(), 0))));

			if(\session\SessionLib::exists('user')) {
				\session\SessionLib::delete('user');
			}

			ResponseLib::setPending($eStructureCommunity, $cQuotation, ['price' => $pending]);

			$this->assertTrue(\user\ConnectionLib::logInUser($eUser), 'l\'utilisateur jetable se connecte');
			$this->assertEquals(
				$pending,
				ResponseLib::getPending($eStructureCommunity),
				'la connexion d\'un anonyme garde sa session (Connection.l.php, doLogIn), sans quoi les prix saisis avant « Se connecter » sont perdus'
			);

			// Contre-épreuve : une session utilisateur ouverte est déconnectée, et la session vidée.
			\session\SessionLib::set('user', $eUser['id']);

			ResponseLib::setPending($eStructureCommunity, $cQuotation, ['price' => $pending]);

			$this->assertTrue(\user\ConnectionLib::logInUser($eUser), 'la seconde connexion passe');
			$this->assertEquals([], ResponseLib::getPending($eStructureCommunity), 'une session utilisateur ouverte est vidée à la connexion : sans ce cas, le test ne saurait pas échouer');

		} finally {

			ResponseLib::clearPending($eStructureCommunity);

			foreach($keys as $key) {
				if(array_key_exists($key, $session)) {
					\session\SessionLib::set($key, $session[$key]);
				} else if(\session\SessionLib::exists($key)) {
					\session\SessionLib::delete($key);
				}
			}

		}

	}

	/**
	 * (g decies) L'encart « Vous avez déjà un compte ? » ne se rend qu'à qui n'est pas
	 * connecté : le compte n'aurait rien à lui offrir, et le bouton le reconnecterait.
	 */
	public function testAccountNoticeOnlyForAnonymous(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);
		$eCommunity = new \structure\Community(['fqn' => self::COMMUNITY_FQN, 'quotationHelp' => NULL]);

		$h = new ResponseUi($eStructureCommunity, '', new Response(), $eCommunity, new Response(), FALSE, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getPrices(new \Collection(), [], []);
		$this->assertTrue(str_contains($h, '/user/log:form?redirect='), 'un anonyme voit l\'encart qui le connecte');

		$h = new ResponseUi($eStructureCommunity, '', new Response(), $eCommunity, new Response(), TRUE, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getPrices(new \Collection(), [], []);
		$this->assertFalse(str_contains($h, '/user/log:form'), 'qui est connecté ne le voit pas');

	}

	/** Le message que l'écran afficherait pour le premier refus relevé. */
	private function getMessage(\FailWatch $fw): ?string {
		return $fw->format()[0][1] ?? NULL;
	}

	/**
	 * (h) Le formulaire de l'étape 2 poste à l'adresse du réseau et porte le jeton.
	 *
	 * Un formulaire ajax ne poste que ce qu'il contient : sans le jeton, l'action ne retrouvait
	 * pas l'invitation, et c'est l'adresse de l'action qui nomme le réseau. Rendu par la vraie
	 * méthode, pour que le contrôle lise ce que le navigateur recevra.
	 */
	public function testStructureFormCarriesToken(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);

		$h = new ResponseUi($eStructureCommunity, 'zztestinvitation', new Response(), $this->getCommunity(), eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getStructure(ContributeLib::getStructure([]), 1, ['prices']);

		$this->assertTrue(str_contains($h, 'data-ajax-form="'.ResponseUi::urlCommunity($this->getCommunity()).':doStructure"'), 'le formulaire poste à l\'adresse du réseau');
		$this->assertEquals(0, preg_match('/name="community"/', $h), 'qui n\'a plus à poster son identifiant');
		$this->assertEquals(1, preg_match('/name="invitation"[^>]*value="zztestinvitation"/', $h), 'le jeton d\'invitation est posté');
		$this->assertTrue(str_contains($h, 'name="consent"'), 'le consentement est posté');
		$this->assertEquals(0, preg_match('/<input[^>]*name="(email|legalPostcode|name)"[^>]*required|<input[^>]*required[^>]*name="(email|legalPostcode|name)"/', $h), 'aucun champ texte ne refuse par une bulle du navigateur');

		$h = new ResponseUi($eStructureCommunity, '', new Response(), $this->getCommunity(), eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getStructure(ContributeLib::getStructure([]), 1, ['prices']);

		$this->assertTrue(str_contains($h, 'data-ajax-form="'.ResponseUi::urlCommunity($this->getCommunity()).':doStructure"'), 'le lien ouvert poste à la même adresse');
		$this->assertEquals(0, preg_match('/name="(invitation|response)"/', $h), 'et aucun jeton, puisqu\'il n\'y en a pas');

	}

	/**
	 * (h bis) Le lien personnel mène droit à ses prix, sans le mode d'emploi ni le raccourci du
	 * compte d'une réponse neuve.
	 *
	 * « Confirmer mes prix » mène droit à « Envoyé ». Une réponse neuve, elle, lit le mode
	 * d'emploi du réseau.
	 */
	public function testPricesIntroFollowsTheLink(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);
		// Sous l'enveloppe `<main>` que `build()` pose en base : c'est la valeur que `EditorUi::value()` lit.
		$eCommunity = new \structure\Community(['fqn' => self::COMMUNITY_FQN, 'quotationHelp' => '<main><p>zzTest mode d\'emploi</p></main>']);
		$eResponse = new Response(['id' => 1, 'name' => 'zzTest ferme', 'token' => 'zztesttoken', 'updatedAt' => '2026-08-21 10:00:00']);

		$h = new ResponseUi($eStructureCommunity, '', $eResponse, $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getPrices(new \Collection(), ['1_private' => 4.2], []);

		$this->assertTrue(str_contains($h, 'href="'.ResponseUi::urlCollect($eCommunity, $this->getCollectScreen()).'?origin=restart"'), '« Recommencer de zéro » ramène au lien de la collecte');
		$this->assertFalse(str_contains($h, 'zzTest mode d\'emploi'), 'sans mode d\'emploi');
		$this->assertFalse(str_contains($h, '/user/log:form'), 'ni raccourci du compte');

		$h = new ResponseUi($eStructureCommunity, '', new Response(), $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getPrices(new \Collection(), [], []);

		$this->assertTrue(str_contains($h, 'zzTest mode d\'emploi'), 'une réponse neuve lit le mode d\'emploi');

	}

	/**
	 * (h ter) L'écran « Envoyé » propose l'inscription à qui n'a pas de compte, et à lui seul ;
	 * son fil d'étapes n'existe qu'au bout du tunnel, et n'y rouvre que les prix.
	 */
	public function testSentOffersSignUp(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);
		$eResponse = new Response(['id' => 1, 'name' => 'zzTest ferme', 'token' => 'zztesttoken']);

		$eUser = \user\UserLib::getNew();
		$eUser['roleProducer'] = TRUE;

		$h = new ResponseUi($eStructureCommunity, '', $eResponse, $this->getCommunity(), eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getSent(2, TRUE, $eUser, new \structure\Invite());

		$this->assertTrue(str_contains($h, 'id="user-signup"'), 'sans compte, le formulaire d\'inscription est servi');
		$this->assertTrue(str_contains($h, 'href="'.ResponseUi::urlStep($this->getCommunity(), '', 'zztesttoken', 'prices', $this->getCollectScreen()).'"'), 'au bout du tunnel, le fil d\'étapes rouvre « Vos prix »');
		$this->assertFalse(str_contains($h, 'href="'.ResponseUi::urlStep($this->getCommunity(), '', 'zztesttoken', 'structure', $this->getCollectScreen()).'"'), 'et seulement elle, l\'identité ne se redemandant pas');

		$h = new ResponseUi($eStructureCommunity, '', $eResponse, $this->getCommunity(), eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getSent(2, FALSE, new \user\User(), new \structure\Invite());

		$this->assertFalse(str_contains($h, 'id="user-signup"'), 'connecté, il ne l\'est pas');
		$this->assertFalse(str_contains($h, 'href="'.ResponseUi::urlStep($this->getCommunity(), '', 'zztesttoken', 'prices', $this->getCollectScreen()).'"'), 'confirmée par son lien, la réponse n\'a pas de fil d\'étapes');
		$this->assertFalse(str_contains($h, ResponseUi::urlResponse($this->getCommunity(), 'zztesttoken')), 'et l\'écran ne donne pas le lien de retour : le réseau communique les liens, et celui de modification part dans l\'e-mail de confirmation');

	}

	/**
	 * (h quater) Un réseau sans logo n'a pas de carré vide devant son nom.
	 */
	public function testBannerWithoutLogo(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau', 'type' => \structure\Structure::COMMUNITY, 'logo' => NULL, 'communityType' => NULL]);

		$h = new ResponseUi($eStructureCommunity)->getBanner();

		$eStructureCommunityLogo = new \structure\Structure($eStructureCommunity->getArrayCopy());
		$eStructureCommunityLogo['logo'] = 'zztestlogo000000000p';

		$this->assertDiffer(new ResponseUi($eStructureCommunityLogo)->getBanner(), $h, 'sans logo, la bannière se rend sans son emplacement');

	}

	/**
	 * (h quinquies) L'encadré des prix repris date la saisie reprise quand des prix le sont, et
	 * se tait sur elle sinon.
	 */
	public function testRepriseStatesFactsOnly(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);
		$eCommunity = $this->getCommunity();
		$eResponse = new Response(['id' => 1, 'name' => 'zzTest ferme', 'token' => 'zztesttoken', 'updatedAt' => '2026-08-21 10:00:00']);

		$h = new ResponseUi($eStructureCommunity, '', $eResponse, $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getPrices(new \Collection(), ['1_private' => 4.2], []);

		$hEmpty = new ResponseUi($eStructureCommunity, '', $eResponse, $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getPrices(new \Collection(), [], []);

		$this->assertDiffer($hEmpty, $h, 'des prix repris ajoutent leur date, que l\'encadré tait sans eux');

	}

	/**
	 * (h sexies) Le nœud de mémoire ne porte qu'un ordre à la fois, et c'est le serveur qui
	 * le choisit : `response.js` ne lit jamais l'adresse.
	 */
	public function testMemoryCarriesOneOrder(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);
		$eCommunity = $this->getCommunity();
		$eResponse = new Response(['id' => 1, 'name' => 'zzTest ferme', 'token' => 'zztesttoken', 'updatedAt' => '2026-08-21 10:00:00']);

		$h = new ResponseUi($eStructureCommunity, '', $eResponse, $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getMemory(FALSE);

		$this->assertTrue(str_contains($h, 'data-token="zztesttoken"'), 'une réponse résolue fait retenir son jeton');
		$this->assertFalse(str_contains($h, 'data-recognize'), 'et rien d\'autre');

		$h = new ResponseUi($eStructureCommunity, '', new Response(), $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getMemory(FALSE);

		$this->assertTrue(str_contains($h, 'data-recognize="'.encode(ResponseUi::urlResponse($eCommunity, '__token__').'?origin=device&collect='.self::COLLECT_HASH).'"'), 'le lien de la collecte ramène sur la réponse retenue, sans la perdre');
		$this->assertFalse(str_contains($h, 'data-token'), 'et n\'a aucun jeton à faire retenir');

		$h = new ResponseUi($eStructureCommunity, '', new Response(), $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getMemory(TRUE);

		$this->assertTrue(str_contains($h, 'data-forget="1"'), '« Recommencer de zéro » fait oublier');
		$this->assertFalse(str_contains($h, 'data-recognize'), 'et ne ramène pas sur ce qu\'il vient d\'oublier');

		$h = new ResponseUi($eStructureCommunity, 'zzinvitationtoken', new Response(), $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getMemory(FALSE);

		$this->assertEquals('', $h, 'un lien personnel encore sans réponse nomme déjà quelqu\'un : aucune mémoire ne le détourne');

	}

	/**
	 * (h septies) L'écran de reconnaissance nomme la ferme avant de montrer un prix.
	 *
	 * Un jeton retenu par un navigateur n'est pas une connexion : sur un poste partagé,
	 * celui qui n'est pas la ferme nommée doit pouvoir le dire avant que l'écran n'ouvre
	 * quoi que ce soit.
	 */
	public function testRecognizedNamesTheStructureFirst(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);
		$eCommunity = $this->getCommunity();
		$eResponse = new Response(['id' => 1, 'name' => 'zzTest ferme', 'token' => 'zztesttoken', 'updatedAt' => '2026-08-21 10:00:00']);

		$h = new ResponseUi($eStructureCommunity, '', $eResponse, $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getRecognized(24);

		$this->assertTrue(str_contains($h, 'zzTest ferme'), 'la ferme est nommée');
		$this->assertTrue(str_contains($h, 'href="'.ResponseUi::urlResponse($eCommunity, 'zztesttoken').'?collect='.self::COLLECT_HASH.'"'), '« Reprendre mes prix » ouvre la réponse, dans la collecte');
		$this->assertTrue(str_contains($h, 'href="'.ResponseUi::urlCollect($eCommunity, $this->getCollectScreen()).'?origin=restart"'), '« Recommencer de zéro » la laisse et fait oublier le jeton, sur le lien de la collecte');
		$this->assertEquals(0, preg_match('/[0-9]+,[0-9]{2}|quotation-price/', $h), 'aucun prix n\'est montré avant la réponse');

		$this->assertDiffer(new ResponseUi($eStructureCommunity, '', $eResponse, $eCommunity, eCollect: $this->getCollectScreen(), eCollectLink: $this->getCollectScreen())->getRecognized(0), $h, 'une réponse qui s\'est retirée des relevés n\'a rien à reprendre');

	}

	/**
	 * (i) La relance annonce exactement ce qu'elle envoie.
	 *
	 * Une réponse sans prix est relancée à l'adresse qu'elle a donnée, qu'elle soit venue
	 * d'un lien personnel ou du lien ouvert. Le bouton lit `reminders`, l'envoi parcourt la
	 * liste : les deux doivent coïncider.
	 */
	public function testRemindersMatchWhatIsSent(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		[$cStructure, $cResponse, $cInvitationPending] = $this->getRespondents();

		CollectLib::addAnswers(new Collect(), $cStructure, $cResponse);

		$reminders = CommunityLib::getReminders($eStructureCommunity, new Collect(), $cStructure, $cResponse, $cInvitationPending, []);
		$counts = CommunityLib::getRespondentCounts($eStructureCommunity, new Collect(), $cStructure, $cResponse, $cInvitationPending);

		$this->assertEquals(
			['zztest.sansprix@example.org', 'zztest.ouvert@example.org', 'zztest.ferme@example.org', 'zztest.attente@example.org'],
			array_column($reminders, 'email'),
			'les deux réponses sans prix à leur propre adresse, la plus récemment modifiée d\'abord, la ferme sans prix qui a une adresse, l\'invitation en attente, et pas la ferme interrompue'
		);

		$this->assertEquals(ResponseUi::urlResponse($this->getCommunity(), 'zztokensansprix'), $reminders[0]['url'], 'la réponse sans prix reçoit son lien de retour, pas un lien d\'invitation neuf');
		$this->assertEquals(ResponseUi::urlResponse($this->getCommunity(), 'zztokenouvert'), $reminders[1]['url'], 'celle du lien ouvert aussi');

		$this->assertEquals(5, $counts['pending'], 'sans réponse : l\'invitation, les deux réponses sans prix, les deux fermes sans prix qui contribuent');
		$this->assertEquals(2, $counts['answered'], 'ont répondu : une réponse et une ferme qui contribue, pas la ferme interrompue qui a encore des prix');
		$this->assertEquals(7, $counts['total'], 'l\'indicateur « sur » compte les deux populations, sans la ferme interrompue');

	}

	/**
	 * (i bis) Chaque rangée comptée « sans réponse » porte la marque que la colonne Réponse lit.
	 *
	 * Une réponse dont les prix ont tous été retirés ou ont expiré garde sa date de dernière
	 * réponse : rien ne disait que l'indicateur la range parmi les « sans réponse » (décision
	 * prise). Le test confronte les rangées aux compteurs du Lib, sur les mêmes rangées
	 * que (i) : autant de marques que de `pending`, et rien sur une ferme interrompue, qui
	 * n'est ni l'un ni l'autre. Les rangées qui ont répondu portent la date d'envoi et le
	 * nombre de prix que la colonne affiche.
	 */
	public function testUnansweredRowsSaySo(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		[$cStructure, $cResponse, $cInvitationPending] = $this->getRespondents();

		CollectLib::addAnswers(new Collect(), $cStructure, $cResponse);

		$counts = CommunityLib::getRespondentCounts($eStructureCommunity, new Collect(), $cStructure, $cResponse, $cInvitationPending);

		$unanswered = array_merge(
			$cInvitationPending->find(fn($e) => $e['unanswered'])->getColumn('pricesCollect'),
			$cStructure->find(fn($e) => $e['unanswered'])->getColumn('pricesCollect'),
			$cResponse->find(fn($e) => $e['unanswered'])->getColumn('pricesCollect')
		);

		$this->assertEquals($counts['pending'], count($unanswered), 'autant de marques que l\'indicateur compte de « sans réponse »');
		$this->assertEquals([], array_filter($unanswered), 'aucune des rangées attendues n\'ayant de prix saisi');
		$this->assertFalse($cStructure[24]['unanswered'] or $cStructure[25]['unanswered'], 'et rien sur une ferme interrompue');

		$this->assertEquals(
			[['2026-09-01 10:00:00', 4], ['2026-09-12 10:00:00', 2]],
			[[$cStructure[23]['answeredAt'], $cStructure[23]['pricesCollect']], [$cResponse[13]['answeredAt'], $cResponse[13]['pricesCollect']]],
			'la ferme et la réponse qui ont répondu portent leur date d\'envoi et leurs prix'
		);

	}

	/**
	 * (i ter) Une adresse relancée ne l'est pas de nouveau avant `REMINDER_DELAY` jours.
	 *
	 * Deux réponses sans prix, relancées il y a six et sept jours : la première est écartée,
	 * la seconde repart. La relance écrit ensuite la sienne, et un second
	 * geste immédiat n'a plus personne à relancer. Les adresses sont en example.org, qu'aucun
	 * envoi de dev ne laisse partir.
	 */
	public function testReminderWaitsForTheDelay(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau', 'type' => \structure\Structure::COMMUNITY, 'communityType' => \structure\Structure::NETWORK]);

		// La borne à sept jours pile ne distingue `>` de `>=` que si l'écriture et la lecture
		// voient le même NOW() : la session MySQL le fige à une date explicite.
		CommunityMail::model()->pdo()->exec("SET timestamp = UNIX_TIMESTAMP('2026-09-15 12:00:00')");

		try {

			// La collecte vient avant les messages : le délai se compte dans celle qui relance,
			// donc une relance rattachée à une autre collecte ne retiendrait pas son adresse.
			$eCollect = $this->seedCollectRequested();

			foreach(['six' => 6, 'sept' => 7] as $identity => $days) {

				ResponseLib::create(new Response([
					'community' => $eStructureCommunity,
					'name' => 'zzTest relance '.$identity,
					'email' => 'zztest.relance'.$identity.'@example.org',
					'legalPostcode' => '69003',
					'organic' => Response::YES,
				]));

				CommunityMailLib::create(new CommunityMail([
					'community' => $eStructureCommunity,
					'collect' => $eCollect,
					'type' => CommunityMail::REMINDER,
					'email' => 'zztest.relance'.$identity.'@example.org',
					'createdAt' => new \Sql('NOW() - INTERVAL '.$days.' DAY'),
				]));

			}

			$this->assertEquals(7, QuotationSetting::REMINDER_DELAY, 'le contrôle éprouve la borne du délai de sept jours');

			$cResponse = ResponseLib::getByCommunity($eStructureCommunity);
			$reminded = CommunityMailLib::getRecent($eStructureCommunity);

			CollectLib::addAnswers(new Collect(), new \Collection(), $cResponse);

			$reminders = CommunityLib::getReminders($eStructureCommunity, new Collect(), new \Collection(), $cResponse, new \Collection(), $reminded);

			$this->assertEquals(['zztest.relancesept@example.org'], array_column($reminders, 'email'), 'relancée il y a six jours : refusée ; il y a sept jours pile : relancée de nouveau');

			$counts = CommunityLib::getRespondentCounts($eStructureCommunity, new Collect(), new \Collection(), $cResponse, new \Collection());

			$this->assertEquals(2, $counts['pending'], 'et les deux restent sans réponse');

			$this->assertEquals(1, CommunityLib::remindQuotation($eStructureCommunity, $eCollect), 'la relance part vers la seule adresse relançable');
			$this->assertEquals(0, CommunityLib::remindQuotation($eStructureCommunity, $eCollect), 'et l\'a écrite : un second geste immédiat ne relance plus personne');

		} finally {
			CommunityMail::model()->pdo()->exec('SET timestamp = DEFAULT');
		}

	}

	/**
	 * S1. Une adresse portée par une invitation, deux réponses et une ferme, sous plusieurs
	 * graphies, ne reçoit qu'un message, et c'est le lien de la réponse la plus récemment
	 * modifiée. La ferme n'est pas lue par `remindQuotation()`, qui la chercherait parmi les
	 * affiliations réelles du réseau : elle est ajoutée en mémoire à la liste, et l'envoi
	 * réel porte l'invitation et les deux réponses.
	 */
	public function testReminderSendsOneMessagePerAddress(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);

		InvitationLib::create(new Invitation([
			'community' => $eStructureCommunity,
			'email' => 'zztest.double@example.org',
		]));

		$eResponseModified = new Response([
			'community' => $eStructureCommunity,
			'name' => 'zzTest double modifiée',
			'email' => 'zztest.double@example.org',
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponseModified);

		$eResponseCreated = new Response([
			'community' => $eStructureCommunity,
			'name' => 'zzTest double créée',
			'email' => 'ZZTest.Double@example.org',
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponseCreated);

		// Créée la première, la réponse modifiée passe après l'autre dans `getByCommunity()` :
		// seule sa date de modification peut la faire gagner.
		$eResponseModified['updatedAt'] = '2026-09-12 10:00:00';
		ResponseLib::update($eResponseModified, ['updatedAt']);

		$eResponseCreated['updatedAt'] = '2026-09-11 10:00:00';
		ResponseLib::update($eResponseCreated, ['updatedAt']);

		$cResponse = ResponseLib::getByCommunity($eStructureCommunity);
		$cInvitationPending = InvitationLib::getPendingByCommunity($eStructureCommunity, $cResponse);

		$this->assertEquals([$eResponseCreated['id'], $eResponseModified['id']], array_keys($cResponse->getArrayCopy()), 'le témoin : sans tri, la réponse créée la dernière viendrait en tête');
		$this->assertEquals(1, $cInvitationPending->count(), 'et l\'invitation reste en attente');

		$cStructure = new \Collection([
			21 => new \structure\Structure(['id' => 21, 'contributes' => TRUE, 'confirmedAt' => NULL, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => 'Zztest.double@example.org']),
		]);

		CollectLib::addAnswers(new Collect(), $cStructure, $cResponse);

		$reminders = CommunityLib::getReminders($eStructureCommunity, new Collect(), $cStructure, $cResponse, $cInvitationPending, []);

		$this->assertEquals(1, count($reminders), 'une invitation, deux réponses et une ferme sur la même adresse : un seul message');
		$this->assertEquals(ResponseUi::urlResponse($this->getCommunity(), $eResponseModified['token']), $reminders[0]['url'], 'et c\'est le lien de la réponse la plus récemment modifiée');

		$eCollect = $this->seedCollectRequested();

		$this->assertEquals(1, CommunityLib::remindQuotation($eStructureCommunity, $eCollect), 'l\'envoi réel part une fois');
		$this->assertEquals(1, CommunityMail::model()->whereCommunity($eStructureCommunity)->whereType(CommunityMail::REMINDER)->count(), 'et écrit une seule ligne de relance');

	}

	/**
	 * S1. Une ferme rattachée et une invitation sur la même adresse : la ferme passe par son
	 * compte plutôt que par une réponse sans compte.
	 */
	public function testReminderPrefersTheStructureToTheInvitation(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);

		$cInvitationPending = new \Collection([
			1 => new Invitation(['id' => 1, 'email' => 'zztest.fermeinvitee@example.org', 'token' => 'zztokenfermeinvitee', 'createdAt' => '2026-09-01 10:00:00']),
		]);

		$eStructureProducer = new \structure\Structure(['id' => 21, 'fqn' => 'zztest-ferme-invitee', 'contributes' => TRUE, 'confirmedAt' => NULL, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => 'zztest.fermeinvitee@example.org']);

		$cStructure = new \Collection([
			21 => $eStructureProducer,
		]);

		CollectLib::addAnswers(new Collect(), $cStructure, new \Collection());

		$reminders = CommunityLib::getReminders($eStructureCommunity, new Collect(), $cStructure, new \Collection(), $cInvitationPending, []);

		$this->assertEquals([\Lime::getUrl().QuotationUi::url($eStructureProducer)], array_column($reminders, 'url'), 'un seul message, avec le lien de la ferme et non celui de l\'invitation');
		$this->assertFalse($reminders[0]['personal'], 'et le texte de la ferme rattachée');

	}

	/**
	 * Une invitation n'est qu'une adresse : portée aussi par une réponse ou par une ferme
	 * rattachée, elle est cette rangée et ne compte pas une ferme de plus, que la rangée ait
	 * répondu ou non (une collecte lisait « 0 sur 8 » pour cinq fermes). Les graphies diffèrent,
	 * comme sur une adresse recopiée à la main.
	 */
	public function testInvitationCarriedByAnotherRowCountsOnce(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$cInvitationPending = new \Collection([
			1 => new Invitation(['id' => 1, 'email' => 'zztest.anatole@example.org', 'token' => 'zztokenpaul', 'createdAt' => '2026-09-01 10:00:00']),
			2 => new Invitation(['id' => 2, 'email' => 'zztest.ferme@example.org', 'token' => 'zztokenferme', 'createdAt' => '2026-09-01 10:00:00']),
			3 => new Invitation(['id' => 3, 'email' => 'zztest.seule@example.org', 'token' => 'zztokenseule', 'createdAt' => '2026-09-01 10:00:00']),
		]);

		$cResponse = new \Collection([
			11 => new Response(['id' => 11, 'name' => 'zzTest Anatole', 'email' => 'ZZTest.Anatole@example.org', 'token' => 'zztokenreponsepaul', 'prices' => 0, 'pricesNetwork' => 0, 'createdAt' => '2026-09-02 10:00:00', 'updatedAt' => NULL, 'invitation' => new Invitation()]),
		]);

		$cStructure = new \Collection([
			21 => new \structure\Structure(['id' => 21, 'name' => 'zzTest ferme', 'fqn' => 'zztest-ferme', 'contributes' => TRUE, 'confirmedAt' => NULL, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => 'zztest.ferme@example.org']),
		]);

		CollectLib::addAnswers(new Collect(), $cStructure, $cResponse);

		$counts = CommunityLib::getRespondentCounts($eStructureCommunity, new Collect(), $cStructure, $cResponse, $cInvitationPending);

		$this->assertEquals(['answered' => 0, 'pending' => 3, 'total' => 3], array_intersect_key($counts, ['answered' => TRUE, 'pending' => TRUE, 'total' => TRUE]), 'trois fermes : la réponse, la ferme rattachée et l\'invitation seule');
		$this->assertEquals(
			['zzTest Anatole', 'zzTest ferme', NULL],
			[$cInvitationPending[1]['sameEmailAs'], $cInvitationPending[2]['sameEmailAs'], $cInvitationPending[3]['sameEmailAs']],
			'chaque invitation portée par une autre rangée en prend le nom, et la page ne la montre pas'
		);

	}

	/**
	 * Une invitation à l'adresse d'une ferme du groupe qui ne contribue pas est cette ferme : elle
	 * ne compte pas une ferme sans réponse, et ni la demande ni la relance ne lui écrivent par le
	 * lien personnel, la ferme ne recevant rien. Une ferme que la saisie refuse ne contribue pas
	 * non plus (`CommunityLib::fillContributes()`), et c'est le même cas.
	 */
	public function testInvitationCarriedByAStructureThatDoesNotContribute(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$cInvitationPending = new \Collection([
			1 => new Invitation(['id' => 1, 'email' => 'ZZTest.Interrompue@example.org', 'token' => 'zztokeninterrompue', 'createdAt' => '2026-09-01 10:00:00']),
		]);

		$cStructure = new \Collection([
			24 => new \structure\Structure(['id' => 24, 'name' => 'zzTest interrompue', 'fqn' => 'zztest-interrompue', 'contributes' => FALSE, 'confirmedAt' => NULL, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => 'zztest.interrompue@example.org']),
		]);

		CollectLib::addAnswers(new Collect(), $cStructure, new \Collection());

		$counts = CommunityLib::getRespondentCounts($eStructureCommunity, new Collect(), $cStructure, new \Collection(), $cInvitationPending);

		$this->assertEquals(['answered' => 0, 'automatic' => 0, 'pending' => 0, 'total' => 0, 'requests' => 0], $counts, 'aucune ferme attendue, aucun message');
		$this->assertEquals('zzTest interrompue', $cInvitationPending[1]['sameEmailAs'], 'l\'invitation prend le nom de la ferme, et la page ne la montre pas');
		$this->assertEquals([], CommunityLib::getReminders($eStructureCommunity, new Collect(), $cStructure, new \Collection(), $cInvitationPending, []), 'la relance ne lui écrit pas non plus');

	}

	/**
	 * Une adresse qui a répondu, par une réponse avec prix ou par une ferme rattachée qui
	 * contribue avec prix, ne reçoit plus « il nous manque vos prix » pour ses autres
	 * rangées. Chaque cas pose son état en mémoire, sans base ni date courante.
	 */
	public function testReminderSkipsAnAddressThatAnswered(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);

		// Une réponse avec prix et une invitation en attente, sous deux graphies. La graphie
		// en capitales est du côté qui a répondu : c'est sa clé qui doit être réduite.
		$cResponse = new \Collection([
			11 => new Response(['id' => 11, 'name' => 'zzTest répondu', 'email' => 'ZZTest.Repondu@example.org', 'token' => 'zztokenrepondu', 'prices' => 2, 'pricesNetwork' => 2, 'createdAt' => '2026-09-01 10:00:00', 'updatedAt' => '2026-09-10 10:00:00']),
		]);

		$cInvitationPending = new \Collection([
			1 => new Invitation(['id' => 1, 'email' => 'zztest.repondu@example.org', 'token' => 'zztokeninvitation', 'createdAt' => '2026-09-01 10:00:00']),
		]);

		CollectLib::addAnswers(new Collect(), new \Collection(), $cResponse);

		$this->assertEquals([], CommunityLib::getReminders($eStructureCommunity, new Collect(), new \Collection(), $cResponse, $cInvitationPending, []), 'une réponse avec prix et une invitation en attente sur la même adresse : aucun message');

		// Une ferme rattachée avec prix et une réponse sans prix, même précaution.
		$cStructure = new \Collection([
			21 => new \structure\Structure(['id' => 21, 'name' => 'zzTest ferme répondu', 'contributes' => TRUE, 'confirmedAt' => '2026-09-10 10:00:00', 'prices' => 3, 'pricesNetwork' => 3, 'legalEmail' => 'ZZTest.FermeRepondu@example.org']),
		]);

		$cResponse = new \Collection([
			12 => new Response(['id' => 12, 'email' => 'zztest.fermerepondu@example.org', 'token' => 'zztokensansprix', 'prices' => 0, 'pricesNetwork' => 0, 'createdAt' => '2026-09-01 10:00:00', 'updatedAt' => NULL]),
		]);

		CollectLib::addAnswers(new Collect(), $cStructure, $cResponse);

		$this->assertEquals([], CommunityLib::getReminders($eStructureCommunity, new Collect(), $cStructure, $cResponse, new \Collection(), []), 'une ferme avec prix et une réponse sans prix sur la même adresse : aucun message');

		// Une réponse avec prix sur une autre adresse.
		$cResponse = new \Collection([
			13 => new Response(['id' => 13, 'name' => 'zzTest autre', 'email' => 'zztest.autre@example.org', 'token' => 'zztokenautre', 'prices' => 4, 'pricesNetwork' => 4, 'createdAt' => '2026-09-01 10:00:00', 'updatedAt' => '2026-09-10 10:00:00']),
			14 => new Response(['id' => 14, 'email' => 'zztest.sansprix@example.org', 'token' => 'zztokensansprix', 'prices' => 0, 'pricesNetwork' => 0, 'createdAt' => '2026-09-02 10:00:00', 'updatedAt' => NULL]),
		]);

		$cInvitationPending = new \Collection([
			2 => new Invitation(['id' => 2, 'email' => 'zztest.attente@example.org', 'token' => 'zztokenattente', 'createdAt' => '2026-09-01 10:00:00']),
		]);

		CollectLib::addAnswers(new Collect(), new \Collection(), $cResponse);

		$this->assertEquals(
			['zztest.sansprix@example.org', 'zztest.attente@example.org'],
			array_column(CommunityLib::getReminders($eStructureCommunity, new Collect(), new \Collection(), $cResponse, $cInvitationPending, []), 'email'),
			'une réponse avec prix sur une autre adresse ne change rien : la réponse sans prix et l\'invitation sont relancées'
		);

	}

	/**
	 * La base compare `email` sans la casse, et le filtre du délai tourne en PHP : une adresse
	 * relancée sous une graphie reste écartée sous une autre, dans les trois populations.
	 */
	public function testReminderIgnoresEmailCase(): void {

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau']);

		CommunityMailLib::create(new CommunityMail([
			'community' => $eStructureCommunity,
			'collect' => new Collect(),
			'type' => CommunityMail::REMINDER,
			'email' => 'ZZTest.Casse@Example.org',
			'createdAt' => new \Sql('NOW() - INTERVAL 2 DAY'),
		]));

		$reminded = CommunityMailLib::getRecent($eStructureCommunity);

		$cInvitationPending = new \Collection([
			1 => new Invitation(['id' => 1, 'email' => 'zztest.casse@example.org', 'token' => 'zztokencasse', 'createdAt' => '2026-09-01 10:00:00']),
		]);

		$cResponse = new \Collection([
			11 => new Response(['id' => 11, 'email' => 'zztest.casse@example.org', 'token' => 'zztokencasse', 'prices' => 0, 'pricesNetwork' => 0, 'createdAt' => '2026-09-01 10:00:00', 'updatedAt' => NULL]),
		]);

		$cStructure = new \Collection([
			21 => new \structure\Structure(['id' => 21, 'contributes' => TRUE, 'confirmedAt' => NULL, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => 'zztest.casse@example.org']),
		]);

		CollectLib::addAnswers(new Collect(), $cStructure, $cResponse);

		$this->assertEquals([], CommunityLib::getReminders($eStructureCommunity, new Collect(), $cStructure, $cResponse, $cInvitationPending, $reminded), 'A@x relancée il y a deux jours : a@x écartée, invitation, réponse et ferme');

	}

	/**
	 * Les rangées de l'onglet Répondants, communes à (i) et (i bis) : trois populations, et dans
	 * chacune une rangée qui a répondu et une qui ne l'a pas fait.
	 *
	 * 24 et 25 ont interrompu leur contribution au réseau : le tableau les dit « interrompu »,
	 * leurs prix n'entrent plus dans ses relevés, et elles ne sont ni comptées ni relancées.
	 */
	private function getRespondents(): array {

		$cInvitationPending = new \Collection([
			1 => new Invitation(['id' => 1, 'email' => 'zztest.attente@example.org', 'token' => 'zztokenattente', 'createdAt' => '2026-09-01 10:00:00']),
		]);

		$cResponse = new \Collection([
			11 => new Response(['id' => 11, 'name' => 'zzTest sans prix', 'department' => '26', 'updatedAt' => '2026-09-10 10:00:00', 'createdAt' => '2026-09-01 10:00:00', 'token' => 'zztokensansprix', 'email' => 'zztest.sansprix@example.org', 'prices' => 0, 'pricesNetwork' => 0, 'invitation' => new Invitation(['id' => 2, 'email' => 'zztest.invitation@example.org'])]),
			12 => new Response(['id' => 12, 'name' => 'zzTest lien ouvert', 'department' => NULL, 'updatedAt' => NULL, 'createdAt' => '2026-09-02 10:00:00', 'token' => 'zztokenouvert', 'email' => 'zztest.ouvert@example.org', 'prices' => 0, 'pricesNetwork' => 0, 'invitation' => new Invitation()]),
			13 => new Response(['id' => 13, 'name' => 'zzTest répondu', 'department' => '07', 'updatedAt' => '2026-09-12 10:00:00', 'createdAt' => '2026-09-03 10:00:00', 'token' => 'zztokenrepondu', 'email' => 'zztest.repondu@example.org', 'prices' => 2, 'pricesNetwork' => 2, 'invitation' => new Invitation(['id' => 3])]),
		]);

		$cStructure = new \Collection([
			21 => new \structure\Structure(['id' => 21, 'name' => 'zzTest ferme', 'department' => '26', 'confirmedAt' => '2026-06-01 10:00:00', 'contributes' => TRUE, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => 'zztest.ferme@example.org']),
			22 => new \structure\Structure(['id' => 22, 'name' => 'zzTest ferme sans adresse', 'department' => NULL, 'confirmedAt' => NULL, 'contributes' => TRUE, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => NULL]),
			23 => new \structure\Structure(['id' => 23, 'name' => 'zzTest ferme répondu', 'department' => '26', 'confirmedAt' => '2026-09-01 10:00:00', 'contributes' => TRUE, 'prices' => 4, 'pricesNetwork' => 4, 'legalEmail' => 'zztest.fermerepondu@example.org']),
			24 => new \structure\Structure(['id' => 24, 'name' => 'zzTest interrompue', 'department' => '26', 'confirmedAt' => '2026-09-05 10:00:00', 'contributes' => FALSE, 'prices' => 0, 'pricesNetwork' => 0, 'legalEmail' => 'zztest.interrompue@example.org']),
			25 => new \structure\Structure(['id' => 25, 'name' => 'zzTest interrompue prix', 'department' => '26', 'confirmedAt' => NULL, 'contributes' => FALSE, 'prices' => 3, 'pricesNetwork' => 3, 'legalEmail' => 'zztest.interrompueprix@example.org']),
		]);

		return [$cStructure, $cResponse, $cInvitationPending];

	}

}
?>
