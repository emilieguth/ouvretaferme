<?php
namespace quotation;

/**
 * Les relevés de prix d'un groupe : ce qu'il ajoute et ce qu'il écarte.
 *
 * Un groupe n'a pas ses relevés de prix, il amende ceux de tous — d'où l'absence
 * d'objet « relevés de prix » à créer. Activer se résume à poser `quotationStatus`, et
 * personnaliser à ajouter des cotations et à en masquer d'autres.
 */
class CommunityLib {

	/**
	 * Les unités qu'un groupe peut choisir.
	 *
	 * Trois, et pas la liste complète : une cotation de groupe se compare entre
	 * adhérents, et multiplier les unités multiplie les prix incomparables.
	 */
	const UNITS = ['one', 'bunch', 'kg'];

	/**
	 * Les unités proposables, celles du référentiel.
	 *
	 * product\Unit est clonée dans chaque structure : sans le filtre, « kg » existe
	 * seize mille fois.
	 */
	public static function getUnits(): \Collection {

		return \product\Unit::model()
			->select(['id', 'singular', 'fqn'])
			->whereStructure(NULL)
			->whereFqn('IN', self::UNITS)
			->getCollection();

	}

	/**
	 * Ce que le groupe règle du calcul de ses prix : les deux parts écartées aux extrêmes
	 * et les deux facteurs du filtre par ratio.
	 *
	 * Construites ensemble à l'enregistrement comme à l'aperçu : l'étape `paired` de
	 * `structure\Community` juge la paire de facteurs, et elle a besoin des deux dans le
	 * même build pour lire l'entrée plutôt que l'élément.
	 *
	 * ⚠️ La case « Les écarter aussi » n'entre pas dans cette liste et l'entrée n'est pas
	 * retouchée avant `build()` : la case ne porte aucune colonne, c'est le script qui vide
	 * les deux champs quand on la décoche, et le formulaire ne part que par lui
	 * (`openAjax()` pose `action="javascript:;"`). Une paire complète postée sans la case
	 * est donc une paire voulue — venue de l'API ou d'un script —, et l'effacer en silence
	 * répondrait « enregistré » à un réglage jeté.
	 */
	const PROPERTIES_TRIMMING = ['quotationTrimLow', 'quotationTrimHigh', 'quotationRatioHigh', 'quotationRatioLow'];

	/**
	 * Active ou coupe les relevés de prix du groupe, et son seuil.
	 */
	public static function updateSettings(\structure\Structure $eStructureCommunity, array $input): void {

		$eCommunity = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$fw = new \FailWatch();

		// ⚠️ `quotationStatus` n'est plus de la partie : l'interrupteur vit dans le paramétrage du
		// groupe, et l'accepter ici le rendrait modifiable depuis un écran qui n'existe que
		// lorsqu'il est déjà allumé.
		// ⚠️ La liste est explicite : une colonne absente d'ici n'est **jamais** construite,
		// donc jamais enregistrée, et une règle posée sur elle dans `properties()` ne
		// s'exécuterait pas non plus.
		$properties = array_merge(['quotationMinimum', 'quotationRegion', 'quotationHelp', 'quotationResponseMinimum', 'quotationOutside'], self::PROPERTIES_TRIMMING);

		$eCommunity->build($properties, $input);

		$fw->validate();

		\structure\CommunityLib::update($eCommunity, $properties);

	}

	/**
	 * Ce que l'envoi du relevé d'une collecte a déjà fait, et ce qui lui reste.
	 *
	 * Rend le nombre d'adresses restantes, le nombre d'adresses servies et la date du dernier
	 * message parti, NULL tant que rien n'est parti.
	 */
	public static function getReport(\structure\Structure $eStructureCommunity, Collect $eCollect): array {

		$reported = CommunityMailLib::getReported($eStructureCommunity, $eCollect);

		return [
			'remaining' => count(self::getPendingReportRecipients($eStructureCommunity, $reported)),
			'sent' => count($reported),
			'sentAt' => ($reported === []) ? NULL : max(array_column($reported, 'reportedAt')),
		];

	}

	public static function countReportRecipients(\structure\Structure $eStructureCommunity, Collect $eCollect): int {

		return count(self::getPendingReportRecipients($eStructureCommunity, CommunityMailLib::getReported($eStructureCommunity, $eCollect)));

	}

	/**
	 * Envoie le relevé d'une collecte aux adresses qui ne l'ont pas encore reçu.
	 *
	 * Un verrou par collecte : le rendu du document prend quelques secondes, et deux clics dans
	 * cet intervalle enverraient deux fois à tout le monde. Les adresses sont relues sous le
	 * verrou, ce qui fait d'un envoi interrompu un envoi à compléter.
	 *
	 * Rend le nombre de messages partis.
	 */
	public static function sendReport(\structure\Structure $eStructureCommunity, Collect $eCollect): int {

		$fw = new \FailWatch();

		$lock = 'quotation-report-'.$eCollect['id'];
		$sent = 0;

		\Cache::redis()->lock(
			$lock,
			function() use($eStructureCommunity, $eCollect, $lock, &$sent) {

				// Cache::lock() ne rend pas la clé quand onSuccess lève : sans ce finally, un rendu
				// en échec bloquerait l'envoi jusqu'à l'expiration du verrou.
				try {

					$reported = CommunityMailLib::getReported($eStructureCommunity, $eCollect);
					$recipients = self::getPendingReportRecipients($eStructureCommunity, $reported);

					if($recipients === []) {

						// Les messages partent avant la transaction qui marque l'envoi, un envoi SMTP ne
						// s'annulant pas : un envoi coupé entre son dernier message et cette transaction
						// n'a plus rien à envoyer, et c'est sa reprise qui ferme la collecte. Une collecte
						// à laquelle rien n'est parti reste ouverte : la marquer fermerait sa reconstruction
						// et effacerait ses réponses sans qu'aucune ferme ait reçu le relevé.
						if($reported !== []) {
							CollectLib::markReported($eCollect);
						}

						CommunityMail::fail('reportSent');
						return;
					}

					$pdf = PdfLib::buildCommunity($eStructureCommunity, $eCollect->getValuationDate(), PdfLib::COMMUNITY, NULL, $eCollect);

					if($pdf === NULL) {
						CommunityMail::fail('reportEmpty');
						return;
					}

					CommunityMailLib::sendReport($eStructureCommunity, \structure\CommunityLib::getByStructure($eStructureCommunity), $eCollect, $pdf, $recipients);

					$sent = count($recipients);

					CollectLib::markReported($eCollect);

				} finally {
					\Cache::redis()->delete($lock);
				}

			},
			fn() => CommunityMail::fail('reportLocked'),
			60
		);

		$fw->validate();

		return $sent;

	}

	private static function getPendingReportRecipients(\structure\Structure $eStructureCommunity, array $reported): array {

		$cResponse = ResponseLib::getByCommunity($eStructureCommunity);
		$cStructure = self::getMembers($eStructureCommunity);

		return self::getReportRecipients($eStructureCommunity, $cStructure, $cResponse, $reported);

	}

	/**
	 * Ce que l'aperçu des réglages montrerait, sans rien enregistrer.
	 *
	 * L'entrée passe par `build()` comme elle le ferait à l'enregistrement : sans lui, un
	 * facteur à zéro diviserait par zéro et une part à cent viderait la série, et l'aperçu
	 * obéirait à des bornes que le formulaire refuse.
	 *
	 * Le groupe construit ici n'est jamais écrit, et n'entre jamais dans la mémoïsation de
	 * `ReferenceLib` : il est passé en argument.
	 */
	public static function getPreviewSettings(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, string $date, array $input): array {

		$fw = new \FailWatch();

		$eCommunityPreview = new \structure\Community($eCommunity->getArrayCopy());

		$eCommunityPreview->build(self::PROPERTIES_TRIMMING, $input);

		$fw->validate();

		return ReferenceLib::simulateCommunity($eStructureCommunity, $eCommunityPreview, $date);

	}

	/**
	 * Les structures du groupe, avec la fraîcheur de leurs prix.
	 *
	 * Toutes les affiliées, y compris celles qui ont coupé leur contribution : un
	 * administrateur doit voir qui alimente et qui a cessé, la seconde information
	 * étant la plus utile des deux. Une ferme qui ne peut pas saisir ses prix ne contribue
	 * pas, quoi que le groupe lui demande (`fillContributes()`).
	 *
	 * La date retenue est celle de la **dernière confirmation** et non du dernier
	 * prix écrit : confirmer sans rien changer est une participation, et ne pas la
	 * compter ferait passer pour absent un producteur qui relit ses prix.
	 *
	 * `$structuresArrested` sont les fermes qu'une collecte a arrêtées à sa fin
	 * (`CollectStructure`) : celles qui ont quitté le groupe depuis s'ajoutent aux affiliées,
	 * contributrices comme elles l'étaient alors, et portent `left`.
	 */
	public static function getMembers(\structure\Structure $eStructureCommunity, array $structuresArrested = []): \Collection {

		$cAffiliation = \structure\Affiliation::model()
			->select([
				'structureProducer' => \structure\Structure::getSelection(),
				'contributes' => new \Sql('MAX(contributesQuotation)', 'bool'),
			])
			->whereStructureCommunity($eStructureCommunity)
			->group(['structureProducer'])
			->getCollection(index: 'structureProducer');

		$structuresLeft = array_diff($structuresArrested, $cAffiliation->getKeys());
		$left = array_flip($structuresLeft);

		if($structuresLeft !== []) {

			$cStructureLeft = \structure\Structure::model()
				->select(\structure\Structure::getSelection())
				->whereId('IN', $structuresLeft)
				->getCollection();

			foreach($cStructureLeft as $eStructureLeft) {
				$cAffiliation[$eStructureLeft['id']] = new \structure\Affiliation([
					'structureProducer' => $eStructureLeft,
					'contributes' => TRUE,
				]);
			}

		}

		$cStructure = new \Collection();
		$cCountry = \user\CountryLib::getAll();

		foreach($cAffiliation as $eAffiliation) {

			$eStructureProducer = $eAffiliation['structureProducer'];

			$countryCode = ($eStructureProducer['legalCountry']->notEmpty() and $cCountry->offsetExists($eStructureProducer['legalCountry']['id'])) ?
				$cCountry[$eStructureProducer['legalCountry']['id']]['code'] :
				NULL;

			$eStructureProducer['department'] = QuotationSetting::getAreaDepartment($countryCode, $eStructureProducer['legalPostcode']);
			$eStructureProducer['contributes'] = $eAffiliation['contributes'];
			$eStructureProducer['left'] = array_key_exists($eStructureProducer['id'], $left);
			$eStructureProducer['confirmedAt'] = NULL;

			$cStructure[$eStructureProducer['id']] = $eStructureProducer;

		}

		if($cStructure->empty()) {
			return $cStructure;
		}

		self::fillContributes($cStructure);

		$cSubmission = Submission::model()
			->select([
				'structure',
				'confirmedAt' => new \Sql('MAX(confirmedAt)', 'string'),
			])
			->whereStructure('IN', $cStructure->getIds())
			->group(['structure'])
			->getCollection();

		foreach($cSubmission as $eSubmission) {
			$cStructure[$eSubmission['structure']['id']]['confirmedAt'] = $eSubmission['confirmedAt'];
		}

		$today = \Clock::date();

		$prices = self::countPrices('structure', $cStructure, $today);
		$pricesNetwork = self::countPrices('structure', $cStructure, $today, $eStructureCommunity);

		foreach($cStructure as $eStructureProducer) {
			$eStructureProducer['prices'] = $prices[$eStructureProducer['id']];
			$eStructureProducer['pricesNetwork'] = $pricesNetwork[$eStructureProducer['id']];
		}

		return $cStructure->sort(fn($a, $b) => ($b['confirmedAt'] ?? '') <=> ($a['confirmedAt'] ?? ''));

	}

	/**
	 * Une ferme contribue aux relevés quand le groupe le lui demande et qu'elle peut saisir ses
	 * prix (`Structure::acceptQuotation()`, la règle qui lui ouvre sa page de saisie,
	 * `MenuLib`) : celle qui ne le peut pas n'aurait nulle part où répondre, il n'y a rien à
	 * lui réclamer. `quotable` porte la seconde condition, que le tableau du gestionnaire dit
	 * sur son nom.
	 *
	 * Les productions se lisent ici pour tout le lot, une requête, et se posent sur chaque ferme
	 * avant `acceptQuotation()`, qui irait sinon les chercher ferme par ferme
	 * (`Structure::productions()`). La sélection des fermes doit porter `type` et `isLegal`, que
	 * la règle lit aussi.
	 */
	public static function fillContributes(\Collection $cStructure): void {

		$ccProduction = \structure\ProductionLib::getByStructures($cStructure);

		foreach($cStructure as $eStructureProducer) {

			$eStructureProducer['cProduction'] = $ccProduction->offsetExists($eStructureProducer['id']) ? $ccProduction[$eStructureProducer['id']] : new \Collection();
			$eStructureProducer['quotable'] = $eStructureProducer->acceptQuotation();
			$eStructureProducer['contributes'] = ($eStructureProducer['contributes'] and $eStructureProducer['quotable']);

		}

	}

	/**
	 * Les prix ouverts à une date, par ferme ou par réponse, zéro compris.
	 *
	 * Avec un réseau, seuls comptent les prix des cotations générales et des siennes : ce sont
	 * celles que ses relevés lisent. Une cotation qu'une ferme a mise en pause sort de l'arrêté
	 * de la date (`PauseLib::getPairs()`) : son prix ne compte pas, comme dans le décompte que la
	 * ferme lit sur sa page (`SuggestionLib::getStatus()`). Une réponse sans compte n'a pas de pause.
	 */
	public static function countPrices(string $property, \Collection $c, string $date, \structure\Structure $eStructureCommunity = new \structure\Structure(), Collect $eCollect = new Collect()): array {

		$prices = array_fill_keys($c->getIds(), 0);

		if($c->empty()) {
			return $prices;
		}

		$mSuggestion = Suggestion::model()
			->select([
				$property,
				'prices' => $eStructureCommunity->empty() ?
					new \Sql('COUNT(*)', 'int') :
					new \Sql('COUNT(DISTINCT quotation, type)', 'int'),
			])
			->where($property, 'IN', $c->getIds())
			->whereStartsAt('<=', $date)
			->whereEndsAt('>=', $date)
			->group([$property]);

		if($eStructureCommunity->notEmpty()) {
			$mSuggestion->whereQuotation('IN', self::getQuotationsSql($eStructureCommunity, $eCollect));
		}

		if($property === 'structure') {
			PauseLib::applyNotPaused($mSuggestion, $date);
		}

		foreach($mSuggestion->getCollection() as $eSuggestion) {
			$prices[$eSuggestion[$property]['id']] = $eSuggestion['prices'];
		}

		return $prices;

	}

	/**
	 * Les cotations que ce réseau demande, réduites aux filières d'une collecte quand elle en
	 * borne. Aucune ligne de filière vise toutes les filières, et ne pose donc aucun filtre.
	 */
	public static function getQuotationsSql(\structure\Structure $eStructureCommunity, Collect $eCollect = new Collect()): \Sql {

		$sectors = $eCollect->empty() ? [] : $eCollect['cSector']->getIds();

		return new QuotationModel()
			->select('id')
			->or(
				fn() => $this->whereCommunity(NULL),
				fn() => $this->whereCommunity($eStructureCommunity)
			)
			->whereSector('IN', $sectors, if: $sectors !== [])
			->getSql();

	}

	/**
	 * Le catalogue du réseau : les cotations générales et les siennes, rangées par filière.
	 *
	 * Chaque cotation porte `excluded` quand le réseau l'a masquée, `locked` quand sa
	 * filière est désactivée pour le réseau, et la saison qu'elle a pour lui
	 * (`CommunityQuotationLib::applySeasons()`). `$eQuotation` borne la lecture à une cotation,
	 * `$eSector` à une filière, `$quotations` à une liste d'identifiants.
	 */
	public static function getCatalog(\structure\Structure $eStructureCommunity, Quotation $eQuotation = new Quotation(), Sector $eSector = new Sector(), array $quotations = []): \Collection {

		$select = Quotation::getSelection();
		$select['unit'] = ['id', 'singular', 'short', 'fqn'];
		$select['plant'] = ['id', 'name', 'fqn'];
		$select['sector'] = ['name', 'position', 'community'];

		$mQuotation = Quotation::model()
			->select($select)
			->whereStatus(Quotation::ACTIVE)
			->or(
				fn() => $this->whereCommunity(NULL),
				fn() => $this->whereCommunity($eStructureCommunity)
			);

		if($eQuotation->notEmpty()) {
			$mQuotation->whereId($eQuotation);
		}

		if($eSector->notEmpty()) {
			$mQuotation->whereSector($eSector);
		}

		if($quotations !== []) {
			$mQuotation->whereId('IN', $quotations);
		}

		$cQuotation = SuggestionLib::sortByPlant($mQuotation->getCollection(index: 'id'));

		CommunityQuotationLib::applySeasons($eStructureCommunity, $cQuotation);

		$excluded = self::getExclusions($eStructureCommunity);
		$locked = SectorLib::getExclusions($eStructureCommunity);

		// Le groupe entier sur ses propres cotations, et non son seul id : `Quotation::acceptUpdate()`
		// lit son type pour dire si la saison se règle. Le catalogue ne porte que les cotations de
		// base et celles de ce groupe.
		foreach($cQuotation as $eQuotationCatalog) {
			$eQuotationCatalog['excluded'] = isset($excluded[$eQuotationCatalog['id']]);
			$eQuotationCatalog['locked'] = isset($locked[$eQuotationCatalog['sector']['id']]);
			if($eQuotationCatalog['community']->notEmpty()) {
				$eQuotationCatalog['community'] = $eStructureCommunity;
			}
		}

		return $cQuotation;

	}

	/**
	 * Ajoute une cotation au groupe.
	 *
	 * L'espèce est facultative — un panier ou un mélange n'en a pas. La saison se
	 * choisit à l'ajout, et couvre l'année entière quand rien n'est posté.
	 */
	public static function createQuotation(\structure\Structure $eStructureCommunity, array $input): void {

		$fw = new \FailWatch();

		$eQuotation = new Quotation([
			'community' => $eStructureCommunity,
			'aliases' => [],
			'seasonMonths' => range(1, 12),
			'position' => 0,
			'status' => Quotation::ACTIVE,
		]);

		// L'unité, l'espèce, la filière, le nom et son doublon, et la saison sont vérifiés par les
		// étapes de Quotation::properties(), que build() joue ici comme à la modification : le nom
		// se construit après les trois autres propriétés de la clé unique, que son contrôle du
		// doublon lit.
		$eQuotation->build(['sector', 'unit', 'plant', 'name', 'seasonMonths'], $input);

		$fw->validate();

		QuotationLib::create($eQuotation);

	}

	/**
	 * La cotation du groupe que `$eQuotation` doublerait sous le nom `$name`, avec son statut. Le
	 * nom est passé à part parce que le contrôle tourne avant que build() ne le pose sur l'élément.
	 *
	 * ⚠️ Sans espèce, la clé unique de la table ne protège rien : `plant` est nullable,
	 * MySQL tient deux NULL pour distincts, et l'insertion d'un doublon exact est
	 * acceptée, mesuré. Le contrôle est donc applicatif. Les inactives ne comptent pas
	 * alors : retirer une cotation la désactive au lieu de la supprimer, pour garder les
	 * prix déjà déclarés et les arrêtés qui la portent, et une homonyme retirée hier ne
	 * doit pas interdire d'en recréer une.
	 *
	 * Avec une espèce, la clé unique tient toutes les lignes, inactives comprises : les
	 * compter ici refuse l'écriture que MySQL refuserait par une exception. Aucun geste ne
	 * réactive une cotation retirée, d'où le statut rendu, qui donne à l'appelant un message
	 * propre à ce cas.
	 */
	public static function getQuotationDuplicate(Quotation $eQuotation, string $name): Quotation {

		$ePlant = $eQuotation['plant'];

		$mQuotation = Quotation::model()
			->select(['id', 'status'])
			->whereCommunity($eQuotation['community'])
			->whereSector($eQuotation['sector'])
			->whereName($name)
			->whereUnit($eQuotation['unit']);

		if($ePlant->empty()) {
			$mQuotation
				->wherePlant(NULL)
				->whereStatus(Quotation::ACTIVE);
		} else {
			$mQuotation->wherePlant($ePlant);
		}

		if($eQuotation->exists()) {
			$mQuotation->whereId('!=', $eQuotation['id']);
		}

		return $mQuotation->get();

	}

	/**
	 * Retire une cotation du groupe.
	 *
	 * Désactivée et non supprimée : ses prix déjà déclarés restent, et les arrêtés
	 * qui la portent gardent un sens.
	 */
	public static function deleteQuotation(\structure\Structure $eStructureCommunity, Quotation $eQuotation): void {

		if($eQuotation['community']->empty() or $eQuotation['community']->is($eStructureCommunity) === FALSE) {
			throw new \NotExpectedAction('Cotation étrangère au groupe');
		}

		$eQuotation['status'] = Quotation::INACTIVE;
		$eQuotation['updatedAt'] = new \Sql('NOW()');

		QuotationLib::update($eQuotation, ['status', 'updatedAt']);

	}

	/**
	 * Les cotations cochées dans l'onglet Cotations, relues dans le catalogue du réseau : un identifiant se
	 * forge, et l'onglet ne montre que les cotations générales et celles du réseau, hors des filières qu'il
	 * a désactivées. Un seul identifiant étranger refuse toute la sélection.
	 */
	public static function getCatalogSelection(\structure\Structure $eStructureCommunity, array $ids): \Collection {

		$quotations = array_values(array_unique(array_map(intval(...), $ids)));

		if($quotations === []) {
			throw new \NotExpectedAction('No quotation');
		}

		$cQuotation = self::getCatalog($eStructureCommunity, quotations: $quotations);

		if(
			$cQuotation->count() !== count($quotations) or
			$cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['locked'])->notEmpty()
		) {
			throw new \NotExpectedAction('Quotation not in catalog');
		}

		return $cQuotation;

	}

	/**
	 * La saison commune aux cotations, telle que le réseau la lit, ou aucun mois quand elles en ont plusieurs.
	 */
	public static function getSeasonShared(\Collection $cQuotation): array {

		$seasons = array_unique($cQuotation->makeArray(fn(Quotation $eQuotation) => implode(',', $eQuotation['seasonMonths'])));

		return (count($seasons) === 1) ? $cQuotation->first()['seasonMonths'] : [];

	}

	/**
	 * Donne la même saison aux cotations cochées. Une cotation du réseau la prend pour elle-même, comme par
	 * son panneau (`quotation:doUpdate`), une cotation générale la prend pour le réseau seul
	 * (`CommunityQuotationLib::setSeason()`), qui lui rend la saison générale quand les mois sont les siens.
	 *
	 * Tout est construit avant la première écriture : un refus ne laisse pas la moitié de la sélection réglée.
	 */
	public static function updateSeasonCollection(\structure\Structure $eStructureCommunity, \Collection $cQuotation, array $input): void {

		$fw = new \FailWatch();

		$cQuotationOwn = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['community']->notEmpty());
		$cCommunityQuotation = new \Collection();

		// Un refus de la saison est le même pour toutes : la boucle s'arrête au premier, qui porte le message.
		foreach($cQuotationOwn as $eQuotation) {

			$eQuotation->validate('canUpdate', 'acceptUpdate');
			$eQuotation->build(['seasonMonths'], $input);

			$fw->validate();

		}

		foreach($cQuotation as $eQuotation) {

			if($eQuotation['community']->notEmpty()) {
				continue;
			}

			$eCommunityQuotation = new CommunityQuotation(['community' => $eStructureCommunity]);
			$eCommunityQuotation->build(['quotation', 'seasonMonths'], ['quotation' => $eQuotation['id']] + $input);

			$fw->validate();

			$cCommunityQuotation[] = $eCommunityQuotation;

		}

		Quotation::model()->beginTransaction();

		foreach($cQuotationOwn as $eQuotation) {
			QuotationLib::update($eQuotation, ['seasonMonths']);
		}

		Quotation::model()->commit();

		// Hors de la transaction : `CommunityQuotationLib::write()` verrouille la ligne de chaque cotation le
		// temps de la décision, puis valide, et ne crée une ligne absente qu'une fois le verrou rendu. Sous une
		// transaction englobante, les verrous de toute la sélection se cumuleraient jusqu'à la fin, et deux
		// gestes qui se croisent sur les mêmes lignes s'attendraient l'un l'autre. Chaque ligne reste juste
		// à elle seule, et les refus sont tous levés plus haut, avant la première écriture.
		foreach($cCommunityQuotation as $eCommunityQuotation) {
			CommunityQuotationLib::setSeason($eCommunityQuotation);
		}

	}

	/**
	 * Retire les cotations du réseau parmi les cotations cochées, et rend leur nombre. Une cotation générale ne
	 * se retire pas, elle s'éteint par son interrupteur : elle reste où elle est.
	 */
	public static function deleteQuotationCollection(\structure\Structure $eStructureCommunity, \Collection $cQuotation): int {

		$cQuotationOwn = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['community']->notEmpty());

		if($cQuotationOwn->empty()) {
			throw new \NotExpectedAction('No quotation of the community');
		}

		Quotation::model()->beginTransaction();

		foreach($cQuotationOwn as $eQuotation) {
			self::deleteQuotation($eStructureCommunity, $eQuotation);
		}

		Quotation::model()->commit();

		return $cQuotationOwn->count();

	}

	/**
	 * Ce que l'onglet Répondants compte : qui a répondu, qui reste sans réponse, et à qui
	 * la relance écrira.
	 *
	 * Les deux populations se mêlent, et c'est le sujet de l'écran : les fermes
	 * rattachées, qui saisissent depuis leur compte, et les réponses sans compte
	 * arrivées par les liens du réseau. Qui a répondu est posé par
	 * `CollectLib::addAnswers()`, que l'appelant joue avant. Une ferme dont la contribution
	 * est interrompue n'est ni l'un ni l'autre : ses prix n'entrent plus dans les relevés du
	 * réseau, et le tableau la dit « interrompue ».
	 *
	 * Une rangée sans réponse dont l'adresse a répondu par une autre rangée n'est ni l'un ni
	 * l'autre non plus : c'est la même boîte, comptée une fois. Elle reçoit `sameEmailAs`,
	 * le nom de la rangée qui a répondu.
	 *
	 * Une invitation n'est qu'une adresse : portée aussi par une réponse ou par une ferme du
	 * groupe, elle est cette rangée, qu'elle ait répondu ou non, et prend son nom. Une ferme qui
	 * ne contribue pas la porte aussi : l'adresse est la sienne, et le groupe n'attend rien
	 * d'elle. Deux réponses, ou une réponse et une ferme, restent deux rangées, chacune un nom
	 * à elle.
	 *
	 * `requests` est le nombre de boîtes auxquelles la demande d'une collecte écrira.
	 *
	 * `automatic` compte, parmi `answered`, les fermes dont seul le suivi automatique a confirmé les prix
	 * (`CollectLib::getConfirmations()`) : une réponse sans compte n'a pas de suivi, elle est toujours
	 * saisie.
	 *
	 * Chaque rangée reçoit `unanswered`, que le tableau lit : les compteurs et les rangées
	 * tiennent la règle d'un seul endroit.
	 */
	public static function getRespondentCounts(\structure\Structure $eStructureCommunity, Collect $eCollect, \Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending): array {

		$pending = 0;
		$answered = 0;
		$automatic = 0;
		$answeredEmails = self::getAnsweredEmails($cStructure, $cResponse);
		$carriedEmails = $answeredEmails + self::getCarriedEmails($cStructure, $cResponse);

		foreach($cInvitationPending as $eInvitation) {

			$eInvitation['sameEmailAs'] = $carriedEmails[CommunityMailLib::getEmailKey($eInvitation['email'])] ?? NULL;
			$eInvitation['unanswered'] = ($eInvitation['sameEmailAs'] === NULL);

			// `CollectLib::addAnswers()` pose ces deux-là sur les deux autres populations et ne
			// voit pas celle-ci : une adresse invitée n'a ni réponse ni prix à elle, ce qu'elle a
			// est à la rangée qui a répondu pour elle. C'est ici que cette population est
			// normalisée, et la colonne Réponse les lit sans garde sur les trois.
			$eInvitation['answeredAt'] = NULL;
			$eInvitation['answeredAutomatic'] = FALSE;
			$eInvitation['pricesCollect'] = 0;

			if($eInvitation['unanswered']) {
				$pending++;
			}

		}

		foreach($cResponse as $eResponse) {

			if($eResponse['answered']) {
				$eResponse['sameEmailAs'] = NULL;
				$eResponse['unanswered'] = FALSE;
				$answered++;
				continue;
			}

			$eResponse['sameEmailAs'] = $answeredEmails[CommunityMailLib::getEmailKey($eResponse['email'])] ?? NULL;
			$eResponse['unanswered'] = ($eResponse['sameEmailAs'] === NULL);

			if($eResponse['unanswered']) {
				$pending++;
			}

		}

		foreach($cStructure as $eStructureProducer) {

			$eStructureProducer['sameEmailAs'] = NULL;

			if($eStructureProducer['contributes'] === FALSE) {
				$eStructureProducer['unanswered'] = FALSE;
				continue;
			}

			if($eStructureProducer['answered']) {

				$eStructureProducer['unanswered'] = FALSE;
				$answered++;

				if($eStructureProducer['answeredAutomatic']) {
					$automatic++;
				}

				continue;

			}

			if($eStructureProducer['legalEmail'] !== NULL) {
				$eStructureProducer['sameEmailAs'] = $answeredEmails[CommunityMailLib::getEmailKey($eStructureProducer['legalEmail'])] ?? NULL;
			}

			$eStructureProducer['unanswered'] = ($eStructureProducer['sameEmailAs'] === NULL);

			if($eStructureProducer['unanswered']) {
				$pending++;
			}

		}

		return [
			'answered' => $answered,
			'automatic' => $automatic,
			'pending' => $pending,
			'total' => $answered + $pending,
			'requests' => count(self::getRequests($eStructureCommunity, $eCollect, $cStructure, $cResponse, $cInvitationPending)),
		];

	}

	/**
	 * Les adresses qui ont répondu, par une réponse ou par une ferme rattachée qui contribue,
	 * avec le nom de la première rangée qui l'a fait.
	 */
	private static function getAnsweredEmails(\Collection $cStructure, \Collection $cResponse): array {

		$answered = [];

		foreach($cResponse as $eResponse) {

			if($eResponse['answered']) {
				$answered[CommunityMailLib::getEmailKey($eResponse['email'])] ??= $eResponse['name'];
			}

		}

		foreach($cStructure as $eStructureProducer) {

			if(
				$eStructureProducer['contributes'] === TRUE and
				$eStructureProducer['answered'] and
				$eStructureProducer['legalEmail'] !== NULL
			) {
				$answered[CommunityMailLib::getEmailKey($eStructureProducer['legalEmail'])] ??= $eStructureProducer['name'];
			}

		}

		return $answered;

	}

	/**
	 * Les adresses portées par une réponse ou par une ferme rattachée, contributrice ou non,
	 * répondues ou non, avec le nom de la première rangée qui la porte, réponse d'abord comme pour
	 * `getMessages()`.
	 */
	private static function getCarriedEmails(\Collection $cStructure, \Collection $cResponse): array {

		$carried = [];

		foreach($cResponse as $eResponse) {
			$carried[CommunityMailLib::getEmailKey($eResponse['email'])] ??= $eResponse['name'];
		}

		foreach($cStructure as $eStructureProducer) {

			if($eStructureProducer['legalEmail'] !== NULL) {
				$carried[CommunityMailLib::getEmailKey($eStructureProducer['legalEmail'])] ??= $eStructureProducer['name'];
			}

		}

		return $carried;

	}

	/**
	 * Les rangées de la section Fermes auxquelles le réseau peut écrire : `messageKey` nomme la case
	 * de la rangée, NULL quand elle n'en a pas. Rend le nombre de rangées cochables pour un message
	 * (`total`).
	 *
	 * Le réseau n'écrit qu'aux fermes du groupe et à celles qui ont répondu (décidé le
	 * 18/11) : une adresse invitée n'a rien accepté du réseau, et la relance lui porte déjà son
	 * lien. Une invitation en attente garde sa rangée, sans case. Une rangée sans adresse n'a rien à
	 * recevoir. Une ferme sortie du groupe depuis la fin d'une collecte (`left`, `getMembers()`)
	 * reste dans la liste, qui dit qui répondait alors, mais le réseau n'a plus à lui écrire.
	 */
	public static function fillMessageTargets(\Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending): array {

		$counts = ['total' => 0];

		$fill = function(\Element $e, string $key, ?string $email) use(&$counts): void {

			$e['messageKey'] = ($email === NULL) ? NULL : $key;

			if($email !== NULL) {
				$counts['total']++;
			}

		};

		foreach($cInvitationPending as $eInvitation) {
			$eInvitation['messageKey'] = NULL;
		}

		foreach($cStructure as $eStructureProducer) {
			$fill($eStructureProducer, 'structure-'.$eStructureProducer['id'], $eStructureProducer['left'] ? NULL : $eStructureProducer['legalEmail']);
		}

		foreach($cResponse as $eResponse) {
			$fill($eResponse, 'response-'.$eResponse['id'], $eResponse['email']);
		}

		return $counts;

	}

	/**
	 * Les deux raccourcis de cochage de la section Fermes : `selectAnswer` range sous l'un d'eux chaque
	 * rangée qui a une case, pour un message (`fillMessageTargets()`) ou pour une exclusion
	 * (`fillExcludeTargets()`), posés avant. Rend le nombre de rangées de chaque raccourci.
	 *
	 * Les raccourcis suivent la colonne Réponse (`CommunityUi::getRespondentAnswer()`), sur ses
	 * branches et dans leur ordre : une rangée « même adresse que » et une ferme qui ne contribue pas
	 * n'y ont pas d'état, et n'entrent dans aucun des deux. La première partage la boite d'une autre
	 * rangée, qui reçoit l'e-mail pour elle.
	 */
	public static function fillSelectAnswers(\Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending): array {

		$counts = [
			CommunityMail::MESSAGE_UNANSWERED => 0,
			CommunityMail::MESSAGE_ANSWERED => 0,
		];

		$fill = function(\Element $e) use(&$counts): void {

			if($e['messageKey'] === NULL and $e['excludeKey'] === NULL) {
				$e['selectAnswer'] = NULL;
			} else if($e['sameEmailAs'] !== NULL) {
				$e['selectAnswer'] = NULL;
			} else if($e['unanswered']) {
				$e['selectAnswer'] = CommunityMail::MESSAGE_UNANSWERED;
			} else if($e['answeredAt'] !== NULL) {
				$e['selectAnswer'] = CommunityMail::MESSAGE_ANSWERED;
			} else {
				$e['selectAnswer'] = NULL;
			}

			if($e['selectAnswer'] !== NULL) {
				$counts[$e['selectAnswer']]++;
			}

		};

		foreach($cInvitationPending as $eInvitation) {
			$eInvitation['selectAnswer'] = NULL;
		}

		foreach($cStructure as $eStructureProducer) {
			$fill($eStructureProducer);
		}

		foreach($cResponse as $eResponse) {
			$fill($eResponse);
		}

		return $counts;

	}

	/**
	 * Les destinataires d'un message, sur les cases cochées : leur nom et leur adresse, dans l'ordre
	 * de la section Fermes. Une case qui ne nomme aucune rangée cochable de `fillMessageTargets()` ne
	 * compte pas, le POST étant contournable. Une adresse portée par plusieurs rangées cochées, sous
	 * une ou plusieurs graphies (`CommunityMailLib::getEmailKey()`), ne reçoit qu'un e-mail, et garde
	 * le nom et la case de sa première rangée. Les invitations en attente n'y entrent pas, une case
	 * forgée à leur nom ne nomme donc rien.
	 */
	public static function getMessageRecipients(\Collection $cStructure, \Collection $cResponse, array $keys): array {

		$keys = array_flip(array_filter($keys, is_string(...)));
		$recipients = [];

		$add = function(\Element $e, string $name, ?string $email) use($keys, &$recipients): void {

			if($e['messageKey'] === NULL or array_key_exists($e['messageKey'], $keys) === FALSE) {
				return;
			}

			$recipients[CommunityMailLib::getEmailKey($email)] ??= [
				'key' => $e['messageKey'],
				'name' => $name,
				'email' => $email,
			];

		};

		foreach($cStructure as $eStructureProducer) {
			$add($eStructureProducer, $eStructureProducer['name'], $eStructureProducer['legalEmail']);
		}

		foreach($cResponse as $eResponse) {
			$add($eResponse, $eResponse['name'], $eResponse['email']);
		}

		return array_values($recipients);

	}

	/**
	 * Les cases d'exclusion de la section Fermes, posées sur ses rangées de fermes et de réponses sans
	 * compte, qu'elles aient une adresse ou non : une ferme sans adresse, ou sortie du groupe depuis la
	 * fin de la collecte, compte autant qu'une autre. Une invitation en attente n'a rien à exclure, et
	 * une collecte que son état ferme à l'exclusion (`Collect::acceptExclude()`) n'a aucune case.
	 * Rend le nombre de cases.
	 */
	public static function fillExcludeTargets(Collect $eCollect, \Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending): int {

		$accept = $eCollect->acceptExclude();

		foreach($cInvitationPending as $eInvitation) {
			$eInvitation['excludeKey'] = NULL;
		}

		foreach($cStructure as $eStructureProducer) {
			$eStructureProducer['excludeKey'] = $accept ? 'structure-'.$eStructureProducer['id'] : NULL;
		}

		foreach($cResponse as $eResponse) {
			$eResponse['excludeKey'] = $accept ? 'response-'.$eResponse['id'] : NULL;
		}

		return $accept ? $cStructure->count() + $cResponse->count() : 0;

	}

	/**
	 * Les fermes et les réponses sans compte cochées pour l'exclusion (`fillExcludeTargets()`) : une case
	 * qui ne nomme aucune rangée de l'écran ne compte pas, le POST étant contournable, et une ferme
	 * d'une autre collecte ou d'un autre réseau n'en a pas.
	 */
	public static function getSelected(\Collection $cStructure, \Collection $cResponse, array $keys): array {

		$keys = array_flip(array_filter($keys, is_string(...)));

		$selected = fn(\Element $e): bool => ($e['excludeKey'] !== NULL and array_key_exists($e['excludeKey'], $keys));

		return [$cStructure->find($selected), $cResponse->find($selected)];

	}

	/**
	 * Si chaque case cochée nomme une ferme ou une réponse que la collecte exclut déjà : une page ouverte
	 * avant une exclusion les montre encore, et les cocher de nouveau n'a rien à faire.
	 */
	public static function isExcludedAlready(Collect $eCollect, array $keys): bool {

		$keys = array_filter($keys, is_string(...));

		$excluded = array_merge(
			array_map(fn(int $id) => 'structure-'.$id, $eCollect['excluded']['structure']),
			array_map(fn(int $id) => 'response-'.$id, $eCollect['excluded']['response']),
		);

		return ($keys !== [] and array_diff($keys, $excluded) === []);

	}

	/**
	 * Les messages de la relance : une adresse et le lien qu'elle reçoit.
	 *
	 * Une ferme qui a déjà répondu n'est pas relancée : la relance dit « il nous manque vos
	 * prix », et l'écrire à qui vient de les donner l'apprendrait à ne plus lire ces messages.
	 * Une adresse qui a répondu par une rangée n'en reçoit aucun pour ses autres rangées.
	 *
	 * Une adresse de `$reminded` n'est pas relancée : elle a été écrite depuis moins de
	 * `QuotationSetting::REMINDER_DELAY` jours (`CommunityMailLib::getRecent()`).
	 */
	public static function getReminders(\structure\Structure $eStructureCommunity, Collect $eCollect, \Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending, array $reminded): array {
		return self::getMessages($eStructureCommunity, $eCollect, $cStructure, $cResponse, $cInvitationPending, $reminded, request: FALSE);
	}

	public static function getRequests(\structure\Structure $eStructureCommunity, Collect $eCollect, \Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending): array {
		return self::getMessages($eStructureCommunity, $eCollect, $cStructure, $cResponse, $cInvitationPending, [], request: TRUE);
	}

	/**
	 * Les fermes rattachées et les réponses sans compte, jamais les invitations en attente :
	 * le relevé part à qui alimente le groupe, pas à qui y est seulement convié.
	 */
	public static function getReportRecipients(\structure\Structure $eStructureCommunity, \Collection $cStructure, \Collection $cResponse, array $reported): array {
		return self::getMessages($eStructureCommunity, new Collect(), $cStructure, $cResponse, new \Collection(), $reported, request: TRUE);
	}

	/**
	 * Trois populations, trois liens. Une réponse reçoit son lien de retour, qui la ramène sur
	 * sa propre saisie, à l'adresse qu'elle a donnée en répondant. Une ferme rattachée reçoit
	 * son propre écran de saisie. Une invitation reçoit son lien personnel.
	 *
	 * Un lien personnel porte la collecte qui l'envoie : c'est d'elle que le formulaire public prend
	 * son nom et son mot d'accueil, et deux collectes ouvertes n'ont ni l'un ni l'autre en commun.
	 *
	 * Une ferme qui ne contribue pas n'est pas écrite : elle a cessé d'alimenter les relevés du
	 * réseau, ou ne peut pas saisir ses prix, et il n'a rien à lui réclamer. Une invitation à son
	 * adresse ne l'est pas non plus : c'est la même boîte, qui recevrait par le lien personnel ce
	 * que la ferme ne reçoit pas.
	 *
	 * Une adresse portée par plusieurs rangées, sous une ou plusieurs graphies
	 * (`CommunityMailLib::getEmailKey()`), ne reçoit qu'un message : le bouton compte des boîtes.
	 */
	private static function getMessages(\structure\Structure $eStructureCommunity, Collect $eCollect, \Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending, array $reminded, bool $request): array {

		$messages = [];
		$answered = $request ? [] : self::getAnsweredEmails($cStructure, $cResponse);
		$eCommunity = $eStructureCommunity->community();

		$isSkipped = function(string $email) use(&$messages, $answered, $reminded): bool {

			return (
				array_key_exists(CommunityMailLib::getEmailKey($email), $messages) or
				array_key_exists(CommunityMailLib::getEmailKey($email), $answered) or
				CommunityMailLib::findByEmail($reminded, $email) !== NULL
			);

		};

		// Une adresse reçoit le lien de sa réponse la plus récemment modifiée, sinon celui de sa ferme rattachée, sinon celui de son invitation.
		$cResponseWritten = $cResponse
			->find(fn(Response $eResponse) => ($request or $eResponse['answered'] === FALSE), clone: FALSE)
			->sort(fn(Response $eResponseFirst, Response $eResponseSecond) => ($eResponseSecond['updatedAt'] ?? $eResponseSecond['createdAt']) <=> ($eResponseFirst['updatedAt'] ?? $eResponseFirst['createdAt']));

		foreach($cResponseWritten as $eResponse) {

			if($isSkipped($eResponse['email'])) {
				continue;
			}

			$messages[CommunityMailLib::getEmailKey($eResponse['email'])] = [
				'email' => $eResponse['email'],
				'url' => ResponseUi::withCollect(ResponseUi::urlResponse($eCommunity, $eResponse['token']), $eCollect),
				'personal' => TRUE,
			];

		}

		foreach($cStructure as $eStructureProducer) {

			if(
				$eStructureProducer['contributes'] === FALSE or
				($request === FALSE and $eStructureProducer['answered']) or
				$eStructureProducer['legalEmail'] === NULL or
				$isSkipped($eStructureProducer['legalEmail'])
			) {
				continue;
			}

			$messages[CommunityMailLib::getEmailKey($eStructureProducer['legalEmail'])] = [
				'email' => $eStructureProducer['legalEmail'],
				'url' => \Lime::getUrl().QuotationUi::url($eStructureProducer),
				'personal' => FALSE,
			];

		}

		$structuresEmails = [];

		foreach($cStructure as $eStructureProducer) {

			if($eStructureProducer['legalEmail'] !== NULL) {
				$structuresEmails[CommunityMailLib::getEmailKey($eStructureProducer['legalEmail'])] = TRUE;
			}

		}

		foreach($cInvitationPending as $eInvitation) {

			if(
				array_key_exists(CommunityMailLib::getEmailKey($eInvitation['email']), $structuresEmails) or
				$isSkipped($eInvitation['email'])
			) {
				continue;
			}

			$messages[CommunityMailLib::getEmailKey($eInvitation['email'])] = [
				'email' => $eInvitation['email'],
				'url' => ResponseUi::withCollect(ResponseUi::urlInvitation($eCommunity, $eInvitation['token']), $eCollect),
				'personal' => TRUE,
			];

		}

		return array_values($messages);

	}

	/**
	 * Relance en une fois les fermes d'une collecte restées sans réponse.
	 *
	 * La relance appartient à la collecte et non au réseau : deux collectes ouvertes n'attendent
	 * pas les mêmes fermes, et le délai qui espace deux messages se compte dans chacune.
	 *
	 * Rend le nombre d'envois, qui est par construction celui que le bouton annonce.
	 */
	public static function remindQuotation(\structure\Structure $eStructureCommunity, Collect $eCollect): int {

		if($eCollect->acceptRemind() === FALSE) {
			throw new \NotExpectedAction('Collect is not remindable');
		}

		$reminders = self::getRemindable($eStructureCommunity, $eCollect);

		CommunityMailLib::send($eStructureCommunity, $eCollect, CommunityMail::REMINDER, $reminders);

		return count($reminders);

	}

	public static function getRemindable(\structure\Structure $eStructureCommunity, Collect $eCollect): array {

		if($eCollect->acceptRemind() === FALSE) {
			return [];
		}

		return self::getCollectReminders($eStructureCommunity, $eCollect, ...CollectLib::getPopulations($eStructureCommunity));

	}

	/**
	 * Le nombre de relances qu'enverrait chaque collecte relançable, indexé par collecte.
	 *
	 * Les trois populations se chargent une fois pour toutes les collectes, chacune les
	 * réduisant ensuite à son périmètre : les relire par collecte referait à chaque tour les
	 * deux décomptes de prix de `getMembers()`.
	 */
	public static function countRemindable(\structure\Structure $eStructureCommunity, \Collection $cCollect): array {

		$cCollectRemindable = $cCollect->find(fn(Collect $eCollect) => $eCollect->acceptRemind());

		if($cCollectRemindable->empty()) {
			return [];
		}

		$populations = CollectLib::getPopulations($eStructureCommunity);
		$reminders = [];

		// `addAnswers()` pose ses valeurs sur les fermes et les réponses elles-mêmes : chaque tour
		// les compte avant que le suivant ne les réécrive.
		foreach($cCollectRemindable as $eCollect) {
			$reminders[$eCollect['id']] = count(self::getCollectReminders($eStructureCommunity, $eCollect, ...$populations));
		}

		return $reminders;

	}

	private static function getCollectReminders(\structure\Structure $eStructureCommunity, Collect $eCollect, \Collection $cStructure, \Collection $cResponse, \Collection $cInvitationPending): array {

		[$cStructureScope, $cResponseScope, $cInvitationScope] = CollectLib::applyScope($eCollect, $cStructure, $cResponse, $cInvitationPending);

		CollectLib::addAnswers($eCollect, $cStructureScope, $cResponseScope);

		return self::getReminders($eStructureCommunity, $eCollect, $cStructureScope, $cResponseScope, $cInvitationScope, CommunityMailLib::getRecent($eStructureCommunity, $eCollect));

	}

	/**
	 * Les cotations que le réseau masque de ses relevés, indexées par cotation. Une ligne qui ne porte que
	 * la saison du réseau n'éteint rien.
	 */
	public static function getExclusions(\structure\Structure $eStructureCommunity): array {

		$cCommunityQuotation = CommunityQuotation::model()
			->select(['quotation'])
			->whereCommunity($eStructureCommunity)
			->whereExcluded(TRUE)
			->getCollection();

		return array_flip($cCommunityQuotation->getColumnCollection('quotation')->getIds());

	}

	/**
	 * Masque une cotation des relevés du réseau, ou la rend. La saison que le réseau lui a donnée reste.
	 *
	 * ⚠️ L'exclusion ne porte que sur les relevés du réseau et la grille des réponses sans
	 * compte. Les fermes continuent de se voir demander ces prix : ils alimentent aussi les
	 * relevés de prix généraux.
	 */
	public static function updateExclusion(\structure\Structure $eStructureCommunity, array $input, bool $active): Quotation {

		$fw = new \FailWatch();

		if($active === FALSE) {

			$eCommunityQuotation = new CommunityQuotation(['community' => $eStructureCommunity]);
			$eCommunityQuotation->build(['quotation'], $input);

			$fw->validate();

			CommunityQuotationLib::exclude($eCommunityQuotation);

			return $eCommunityQuotation['quotation'];

		}

		$eQuotation = CommunityQuotation::filter($input['quotation'] ?? NULL, 'quotation', fn() => throw new \NotExpectedAction('Missing quotation'));

		$eCommunityQuotation = CommunityQuotation::model()
			->select(['community', 'quotation' => ['sector']])
			->whereCommunity($eStructureCommunity)
			->whereQuotation($eQuotation)
			->whereExcluded(TRUE)
			->get();

		if($eCommunityQuotation->empty()) {
			return $eQuotation;
		}

		if($eCommunityQuotation->acceptActivate() === FALSE) {
			CommunityQuotation::fail('quotation.sector');
		}

		$fw->validate();

		CommunityQuotationLib::activate($eCommunityQuotation);

		return $eQuotation;

	}

	/**
	 * Donne au réseau sa saison d'une cotation de la mercuriale générale, ou lui rend celle de la mercuriale
	 * générale quand il en coche les mois. La cotation générale elle-même ne change pas.
	 */
	public static function updateSeason(\structure\Structure $eStructureCommunity, array $input): Quotation {

		$fw = new \FailWatch();

		$eCommunityQuotation = new CommunityQuotation(['community' => $eStructureCommunity]);
		$eCommunityQuotation->build(['quotation', 'seasonMonths'], $input);

		$fw->validate();

		CommunityQuotationLib::setSeason($eCommunityQuotation);

		return $eCommunityQuotation['quotation'];

	}

}
?>
