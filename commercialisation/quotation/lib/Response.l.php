<?php
namespace quotation;

/**
 * Des prix saisis sans compte, sur la page publique d'un réseau.
 *
 * Une réponse appartient au réseau et non à une ferme : elle n'a ni zone, ni
 * consentement au partage, ni utilisateur. Ses prix n'entrent donc que dans les
 * relevés de ce réseau, et jamais dans la mercuriale générale — c'est
 * `ReferenceLib::getResponseAreas()` qui le tient, en un seul point.
 *
 * ⚠️ Aucun dédoublonnage : deux réponses qui portent le même nom ou la même adresse
 * e-mail restent deux contributeurs, et une ferme qui a déjà un compte peut répondre
 * ici en plus. C'est la décision du 12/09, et c'est pourquoi le réseau doit
 * pouvoir retirer une réponse de ses relevés.
 */
class ResponseLib extends ResponseCrud {

	/**
	 * Les prix de l'étape 1 attendent en session que l'identité de l'étape 2 leur
	 * donne une ligne à qui appartenir.
	 *
	 * Une clé distincte de celle du tunnel public (`ContributeLib::KEY`) : les deux
	 * pages sont ouvertes en même temps sans se parler, et partager la clé ferait
	 * qu'un prix saisi chez un réseau ressortirait dans l'autre tunnel. La clé porte
	 * le réseau pour la même raison, une personne pouvant répondre à deux réseaux.
	 */
	private static function getSessionKey(\structure\Structure $eStructureCommunity): string {
		return 'quotationResponse'.$eStructureCommunity['id'];
	}

	public static function getPending(\structure\Structure $eStructureCommunity): array {

		$key = self::getSessionKey($eStructureCommunity);

		if(\session\SessionLib::exists($key) === FALSE) {
			return [];
		}

		return \session\SessionLib::get($key);

	}

	/**
	 * Seuls les prix renseignés d'une cotation proposée entrent en session : le POST est
	 * libre, et des clés inventées suffisaient à dépasser la taille que le cadriciel
	 * accorde à une session (`SessionLib::write()` lève au-delà), en 500.
	 */
	public static function setPending(\structure\Structure $eStructureCommunity, \Collection $cQuotation, array $input): void {

		$prices = [];
		$input = self::getPriceInput($input);

		foreach($cQuotation as $eQuotation) {

			foreach([Suggestion::PRIVATE, Suggestion::PRO] as $type) {

				$key = $eQuotation['id'].'_'.$type;

				if(($input[$key] ?? '') !== '') {
					$prices[$key] = $input[$key];
				}

			}

		}

		\session\SessionLib::set(self::getSessionKey($eStructureCommunity), $prices);

	}

	/**
	 * Les prix postés, réduits à ce qu'une grille peut envoyer : une valeur texte par clé.
	 *
	 * Le POST est libre, `price` peut arriver en chaîne et chaque valeur en tableau ;
	 * lus tels quels, ils lèvent un avertissement PHP au lieu d'être ignorés.
	 */
	private static function getPriceInput(array $input): array {

		if(array_key_exists('price', $input) === FALSE or is_array($input['price']) === FALSE) {
			return [];
		}

		return array_filter($input['price'], fn($value) => is_string($value));

	}

	public static function clearPending(\structure\Structure $eStructureCommunity): void {
		\session\SessionLib::delete(self::getSessionKey($eStructureCommunity));
	}

	/**
	 * Ce que la deuxième étape du tunnel construit.
	 *
	 * `community` vient de la route, `invitation` du jeton, `token` et `status` du
	 * Lib : aucune des quatre ne se poste. L'identité ne se modifie pas une fois
	 * enregistrée, d'où l'absence de liste de modification.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'email', 'legalPostcode', 'legalCountry', 'organic'];
	}

	/**
	 * Le jeton est posé ici et non par l'appelant : c'est la seule écriture, et un
	 * lien de retour absent laisserait une réponse sans moyen d'être corrigée.
	 */
	public static function create(Response $e): void {

		$e['token'] ??= $e->getNewToken();

		parent::create($e);

	}

	/**
	 * La réponse d'un lien personnel, **quel que soit son statut**.
	 *
	 * Retirée, elle est retrouvée et réactivée plutôt que doublée : `UNIQUE
	 * ["invitation"]` refuserait la seconde, et sans message. Rend un élément vide
	 * quand l'invitation n'a pas encore servi.
	 */
	public static function getByInvitation(Invitation $eInvitation): Response {

		if($eInvitation->empty()) {
			return new Response();
		}

		return Response::model()
			->select(self::getSelectionWithCountry())
			->whereInvitation($eInvitation)
			->get();

	}

	/**
	 * La réponse d'un lien de retour, même règle et même raison.
	 */
	public static function getByToken(string $token): Response {

		return Response::model()
			->select(self::getSelectionWithCountry())
			->whereToken($token)
			->get();

	}

	/**
	 * Le code du pays en plus de la sélection courante : le département d'une réponse se lit sur
	 * le couple pays et code postal, et `Response::getSelection()` ne charge le pays que par sa
	 * clé étrangère, donc sans aucune de ses colonnes.
	 */
	private static function getSelectionWithCountry(): array {

		$select = Response::getSelection();
		$select['legalCountry'] = ['code'];

		return $select;

	}

	/**
	 * Les réponses que le réseau compte, sans celles qu'il a retirées.
	 *
	 * Le filtre sur le statut est celui de `CommunityLib::getCatalog()` : une ligne
	 * retirée reste en base pour que les arrêtés qui la portent gardent un sens, et
	 * elle disparaît de l'écran.
	 */
	public static function getByCommunity(\structure\Structure $eStructureCommunity): \Collection {

		$cResponse = Response::model()
			->select(self::getSelectionWithCountry())
			->whereCommunity($eStructureCommunity)
			->whereStatus(Response::ACTIVE)
			->sort(['createdAt' => SORT_DESC])
			->getCollection(index: 'id');

		// Le compte des prix ouverts est posé ici, jamais lu sous garde par l'écran : une
		// réponse qui n'a rien saisi en porte zéro, elle n'en manque pas la propriété.
		// Le département se lit sur le couple pays et code postal, comme pour une ferme
		// rattachée : un code postal belge n'en a pas.
		foreach($cResponse as $eResponse) {
			$eResponse['prices'] = 0;
			$eResponse['department'] = QuotationSetting::getAreaDepartment($eResponse['legalCountry']->notEmpty() ? $eResponse['legalCountry']['code'] : NULL, $eResponse['legalPostcode']);
		}

		if($cResponse->empty()) {
			return $cResponse;
		}

		$today = \Clock::date();

		$cSuggestion = Suggestion::model()
			->select([
				'response',
				'prices' => new \Sql('COUNT(*)', 'int'),
			])
			->whereResponse('IN', $cResponse->getIds())
			->whereStartsAt('<=', $today)
			->whereEndsAt('>=', $today)
			->group(['response'])
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {
			$cResponse[$eSuggestion['response']['id']]['prices'] = $eSuggestion['prices'];
		}

		// Une réponse ne saisit que sur la grille de son réseau, qui ne propose que les cotations
		// générales et les siennes.
		foreach($cResponse as $eResponse) {
			$eResponse['pricesNetwork'] = $eResponse['prices'];
		}

		return $cResponse;

	}

	/**
	 * Crée la réponse avec l'identité déclarée à la deuxième étape.
	 *
	 * La validation emprunte `ContributeLib::checkStructure()`, qui construit un
	 * élément `structure\Structure` : ce sont les règles du module structure qui
	 * disent ce qu'est un nom ou un code postal recevable, et une page de saisie ne
	 * peut pas accepter ce que l'écran de configuration refuse. Le SIRET n'y entre pas :
	 * un réseau connaît ses fermes et ne le demande pas.
	 *
	 * L'adresse e-mail et le code postal, que le module structure laisse vides, sont
	 * exigés par le schéma de la réponse, dans le même tour que le reste : chaque refus
	 * s'affiche au premier envoi.
	 */
	public static function createIdentity(Response $eResponse, array $input): void {

		$fw = new \FailWatch();

		$structure = ContributeLib::checkStructure($input, ['name', 'legalCountry', 'legalPostcode']);

		$eResponse->build(['email', 'legalPostcode'], $input);

		if(var_filter($input['consent'] ?? NULL, 'bool') === FALSE) {
			Response::fail('consent.accepted');
		}

		$fw->validate();

		// L'étape 2 propose les trois modes de production d'une ferme, et les relevés
		// rangent la conversion avec le bio (`ReferenceLib`, `ResultLib`) : une réponse
		// n'a que les deux segments qui s'agrègent.
		$structure['organic'] = match($structure['organic']) {
			\structure\Structure::YES, \structure\Structure::CONVERSION => Response::YES,
			\structure\Structure::NO => Response::NO,
		};

		$eResponse->build(array_diff(self::getPropertiesCreate(), ['email']), $structure);

		$fw->validate();

		self::create($eResponse);

	}

	/**
	 * Le message de confirmation, à chaque envoi de la grille : sans compte, c'est là que
	 * la personne retrouve son lien de retour. Il nomme la collecte de l'envoi : après sa clôture
	 * il mène au bloc « terminé », et non à la grille d'une autre collecte ouverte entre-temps.
	 */
	public static function sendConfirmation(\structure\Structure $eStructureCommunity, Response $eResponse, Collect $eCollect, int $prices): void {

		$content = new MailUi()->getResponseMail(
			$eStructureCommunity,
			$eCollect,
			$prices,
			ResponseUi::withCollect(ResponseUi::urlResponse($eStructureCommunity->community(), $eResponse['token']), $eCollect),
			TRUE,
			...CommunityMailLib::getCustomized(\mail\CustomizeLib::getByType($eStructureCommunity, CommunityMail::CUSTOMIZE_RESPONSE))
		);

		new \mail\SendLib()
			->setTo($eResponse['email'])
			->setContent(...$content)
			->send();

	}

	/**
	 * Les cotations qu'un réseau propose à ses fermes, avec ce que la réponse a déjà
	 * déclaré.
	 *
	 * Le référentiel de Ouvretaferme plus les cotations propres au réseau, moins celles
	 * qu'il masque : c'est exactement ce que lisent ses relevés, et une ferme ne doit
	 * pas renseigner un prix qui n'y figurera pas.
	 *
	 * Les deux propriétés de prix sont posées sur chaque cotation, vides comprises :
	 * l'UI les lit sans garde, et un défaut posé ici vaut mieux qu'un `??` chez elle.
	 *
	 * Les bornes de l'avertissement de saisie aussi, par `SuggestionLib::addGuards()`, comme
	 * au tunnel public : la grille est la même et les lit sur chaque cotation.
	 *
	 * Une collecte qui borne des filières ne demande que les leurs : la ferme qu'elle appelle
	 * ne doit pas avoir à relire tout le catalogue pour trouver ce qu'on lui demande.
	 */
	public static function getQuotations(\structure\Structure $eStructureCommunity, Response $eResponse, Collect $eCollect = new Collect()): \Collection {

		$exclusions = CommunityLib::getExclusions($eStructureCommunity);
		$sectors = $eCollect->empty() ? [] : $eCollect['cSector']->getIds();

		$select = Quotation::getSelection();
		$select['plant'] = ['id', 'name', 'fqn'];
		$select['unit'] = ['id', 'short', 'singular'];
		// `community` sur la filière et non seulement son nom : c'est lui que lit le tri
		// par espèce, qui range les filières d'un groupe après celles de Ouvretaferme.
		$select['sector'] = ['name', 'position', 'community'];

		$cQuotationAll = Quotation::model()
			->select($select)
			->whereStatus(Quotation::ACTIVE)
			->or(
				fn() => $this->whereCommunity(NULL),
				fn() => $this->whereCommunity($eStructureCommunity)
			)
			->whereSector('IN', $sectors, if: $sectors !== [])
			->getCollection();

		CommunityQuotationLib::applySeasons($eStructureCommunity, $cQuotationAll);

		$cSuggestion = self::getSuggestions($eResponse);
		$month = (int)\Clock::format('n');
		$cQuotation = new \Collection();

		foreach($cQuotationAll as $eQuotation) {

			if(array_key_exists($eQuotation['id'], $exclusions)) {
				continue;
			}

			// Hors saison, une cotation ne se demande pas : le prix saisi n'entrerait
			// dans aucun arrêté, l'agrégation écartant ce qui est hors saison.
			if(in_array($month, (array)$eQuotation['seasonMonths'], TRUE) === FALSE) {
				continue;
			}

			foreach([Suggestion::PRIVATE => 'eQuotationSuggestionPrivate', Suggestion::PRO => 'eQuotationSuggestionPro'] as $type => $propertySuggestion) {
				$eQuotation[$propertySuggestion] = $cSuggestion[$eQuotation['id'].'|'.$type] ?? new Suggestion();
			}

			$cQuotation[$eQuotation['id']] = $eQuotation;

		}

		SuggestionLib::addGuards($cQuotation);

		return SuggestionLib::sortByPlant($cQuotation);

	}

	/**
	 * La grille d'une ferme rattachée sur la page commune d'une collecte
	 * (`CollectLib::getStructureResponse()`) : les cotations de sa page de prix, avec ses prix en
	 * cours, bornées à la grille de la collecte (`getQuotations()`).
	 *
	 * Ses cotations et non celles du réseau : son écriture (`SuggestionLib::updateFromInput()`) ignore
	 * un prix posté hors de sa page, et une case qu'elle n'enregistrerait pas ne doit pas lui être
	 * proposée. Un prix périmé n'est pas repris, comme sur sa page.
	 */
	public static function getQuotationsStructure(\structure\Structure $eStructureProducer, \Collection $cQuotationCollect): \Collection {

		return SuggestionLib::getByStructure($eStructureProducer)
			->find(fn(Quotation $eQuotation) => $cQuotationCollect->offsetExists($eQuotation['id']));

	}

	/**
	 * Le dernier prix ouvert de la réponse pour chaque cotation et circuit.
	 *
	 * Le plus récent l'emporte : la table est temporelle, une correction ferme la ligne
	 * précédente et en ouvre une autre.
	 *
	 * Un prix périmé de lui-même est repris tel quel : c'est la ferme relancée parce que
	 * ses prix ont expiré qui ouvre ce lien, et sa grille lui rend ce qu'elle avait
	 * déclaré. Un prix que la ferme a vidé, lui, n'est pas repris : sa dernière ligne a
	 * été close par la correction, et la reprendre le recréerait au « Confirmer » suivant.
	 */
	private static function getSuggestions(Response $eResponse): array {

		if($eResponse->empty()) {
			return [];
		}

		$cSuggestion = Suggestion::model()
			->select(['id', 'quotation', 'type', 'price', 'startsAt', 'endsAt', 'updatedAt'])
			->whereResponse($eResponse)
			->sort(['startsAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$suggestions = [];

		foreach($cSuggestion as $eSuggestion) {
			$suggestions[$eSuggestion['quotation']['id'].'|'.$eSuggestion['type']] = $eSuggestion;
		}

		return array_filter($suggestions, fn(Suggestion $eSuggestion) => SuggestionLib::isClosedByCorrection($eSuggestion) === FALSE);

	}

	/**
	 * Les prix repris dans les champs, sous la forme que la grille attend.
	 */
	public static function getPrices(\Collection $cQuotation): array {

		$prices = [];

		foreach($cQuotation as $eQuotation) {

			foreach([Suggestion::PRIVATE, Suggestion::PRO] as $type) {

				$eSuggestion = $eQuotation[match($type) {
					Suggestion::PRIVATE => 'eQuotationSuggestionPrivate',
					Suggestion::PRO => 'eQuotationSuggestionPro',
				}];

				if($eSuggestion->notEmpty()) {
					$prices[$eQuotation['id'].'_'.$type] = (float)$eSuggestion['price'];
				}

			}

		}

		return $prices;

	}

	/**
	 * Éprouve les prix de l'étape 1 sans rien écrire.
	 *
	 * Ils attendent en session que l'identité leur donne une ligne, mais les refuser
	 * seulement à l'étape suivante renverrait la personne en arrière sur une erreur
	 * qu'on savait déjà. La vérification passe par `build()` sur un élément jetable,
	 * pour que le refus soit exactement celui de l'écriture.
	 *
	 * Le nombre minimal est un réglage du réseau, plafonné par ce que la grille propose :
	 * hors saison, un réseau qui demande dix prix n'a parfois que trois cotations à offrir,
	 * et sa page ne laisserait plus personne répondre.
	 *
	 * Il vaut aussi pour une réponse connue, à une exception : zéro prix. Vider toute sa
	 * grille est la façon de se retirer des relevés (`updatePrices()`), et le minimum
	 * l'interdirait.
	 */
	public static function checkPrices(\structure\Community $eCommunity, \Collection $cQuotation, Response $eResponse, array $input): void {

		$prices = 0;
		$input = ['price' => self::getPriceInput($input)];

		foreach($cQuotation as $eQuotation) {

			foreach([Suggestion::PRIVATE, Suggestion::PRO] as $type) {

				$key = $eQuotation['id'].'_'.$type;

				if(($input['price'][$key] ?? '') === '') {
					continue;
				}

				new Suggestion(['quotation' => $eQuotation])->buildIndex(['price'], $input, $key);

				$prices++;

			}

		}

		if($eResponse->notEmpty() and $prices === 0) {
			return;
		}

		// Jamais sous un prix, même sur une grille vide : zéro ne crée rien, et l'étape
		// suivante enregistrerait une réponse vide.
		$minimum = max(1, min(self::getPricesMinimum($eCommunity), $cQuotation->count() * 2));

		if($prices < $minimum) {
			\Fail::log($eResponse->notEmpty() ? 'Response::prices.minimumOrEmpty' : 'Response::prices.minimum', [$minimum]);
		}

	}

	/**
	 * Un réseau sans ligne `Community` n'a jamais ouvert ses réglages : il demande ce que
	 * le schéma pose par défaut.
	 */
	public static function getPricesMinimum(\structure\Community $eCommunity): int {

		if($eCommunity->empty()) {
			return \structure\Community::model()->getDefaultValue('quotationResponseMinimum');
		}

		return $eCommunity['quotationResponseMinimum'];

	}

	/**
	 * Enregistre les prix d'une réponse, et la rend aux relevés si elle en avait été
	 * retirée et qu'elle y revient avec au moins un prix.
	 *
	 * Une ligne neuve par prix, la précédente close par `SuggestionLib::close()` et non
	 * supprimée : la table est temporelle, exactement comme pour une ferme, et c'est la
	 * même méthode qui décide qu'une correction du jour même ne laisse pas de pierre
	 * tombale. Un champ vidé clôt sans rouvrir, c'est ainsi qu'on retire un prix.
	 * Rend le nombre de prix ouverts.
	 *
	 * Un envoi qui écrit au moins un prix rattache la réponse à `$eCollect`, la collecte dont
	 * elle a ouvert l'adresse (`CollectResponseLib::answer()`) : c'est là, et seulement là,
	 * qu'elle compte comme répondue. Une grille vidée ne rattache rien.
	 *
	 * Tout est construit avant que rien ne s'écrive : une grille dont un seul prix est
	 * refusé n'enregistre aucun des autres, sinon l'écran afficherait l'erreur sur une
	 * saisie déjà à moitié en base.
	 */
	public static function updatePrices(Response $eResponse, Collect $eCollect, \Collection $cQuotation, array $input): int {

		$fw = new \FailWatch();

		$today = \Clock::date();
		$endsAt = SuggestionLib::getValidUntil();
		$input = ['price' => self::getPriceInput($input)];
		$writes = [];

		foreach($cQuotation as $eQuotation) {

			foreach([Suggestion::PRIVATE, Suggestion::PRO] as $type) {

				$key = $eQuotation['id'].'_'.$type;
				$eSuggestionOld = $eQuotation[match($type) {
					Suggestion::PRIVATE => 'eQuotationSuggestionPrivate',
					Suggestion::PRO => 'eQuotationSuggestionPro',
				}];

				if(($input['price'][$key] ?? '') === '') {
					$writes[] = [$eSuggestionOld, new Suggestion()];
					continue;
				}

				$eSuggestionNew = new Suggestion([
					'response' => $eResponse,
					'quotation' => $eQuotation,
					'type' => $type,
					'startsAt' => $today,
					'endsAt' => $endsAt,
				]);

				// buildIndex() pour le prix seul : il nomme l'erreur price[<cotation>_<circuit>],
				// le nom que la grille donne au data-wrapper de chaque champ de prix, et c'est
				// cette paire qui pose le message sous le champ plutôt que dans le bandeau.
				$eSuggestionNew->buildIndex(['price'], $input, $key);

				$writes[] = [$eSuggestionOld, $eSuggestionNew];

			}

		}

		$fw->validate();

		$saved = 0;

		// Chaque correction ferme une ligne et en ouvre une autre : interrompue entre les
		// deux, la grille garderait des prix fermés sans leur remplaçant.
		Response::model()->beginTransaction();

		foreach($writes as [$eSuggestionOld, $eSuggestionNew]) {

			if($eSuggestionOld->notEmpty()) {
				SuggestionLib::close($eSuggestionOld, $today);
			}

			if($eSuggestionNew->notEmpty()) {
				SuggestionLib::create($eSuggestionNew);
				$saved++;
			}

		}

		// Tout vider date aussi la réponse, « Dernière réponse » disant quand la ferme a agi.
		// Le statut, lui, ne revient qu'avec un prix : une grille vide laisse retirée une
		// réponse que le réseau a retirée.
		if($saved > 0) {
			self::activate($eResponse);
			CollectResponseLib::answer($eCollect, $eResponse);
		} else {
			$eResponse['updatedAt'] = new \Sql('NOW()');
			self::update($eResponse, ['updatedAt']);
		}

		Response::model()->commit();

		return $saved;

	}

	/**
	 * Enregistre la grille d'une ferme rattachée par le chemin de sa page de prix
	 * (`suggestion.p.php`, `doUpdatePrices`) : ses prix, puis sa confirmation, qui la dit
	 * répondue à la collecte ouverte (`CollectLib::fillAnswersUser()`). Aucune réponse ne s'écrit.
	 *
	 * Le POST est réduit aux cases de la grille (`getQuotationsStructure()`) : la page commune
	 * n'écrit que ce qu'elle a montré, et les autres prix de la ferme restent tels quels.
	 */
	public static function updatePricesStructure(\structure\Structure $eStructureProducer, \Collection $cQuotation, array $input): void {

		$keys = [];

		foreach($cQuotation as $eQuotation) {
			foreach([Suggestion::PRIVATE, Suggestion::PRO] as $type) {
				$keys[$eQuotation['id'].'_'.$type] = TRUE;
			}
		}

		SuggestionLib::updateFromInput($eStructureProducer, ['price' => array_intersect_key(self::getPriceInput($input), $keys)]);

		SubmissionLib::confirm($eStructureProducer, SuggestionLib::getByStructure($eStructureProducer));

	}

	/**
	 * Date la dernière saisie de la réponse, et la rend aux relevés du réseau si elle en
	 * avait été retirée.
	 *
	 * À l'enregistrement des prix et jamais à l'ouverture du lien : sinon regarder
	 * suffirait à faire réapparaître, vide, une ligne que le réseau a écartée. La date
	 * est celle que lisent « Dernière réponse » et « Vos prix du … ».
	 */
	public static function activate(Response $eResponse): void {

		$eResponse['status'] = Response::ACTIVE;
		$eResponse['updatedAt'] = new \Sql('NOW()');

		self::update($eResponse, ['status', 'updatedAt']);

	}

	/**
	 * Retire une réponse des relevés du réseau.
	 *
	 * ⚠️ **Désactivée et non supprimée**, comme `CommunityLib::deleteQuotation()` le
	 * fait d'une cotation, et pour une raison de plus : `quotationRespondent` n'est
	 * atteinte par aucune purge, si bien qu'une ligne supprimée y laisserait des
	 * références mortes à jamais. Les prix, eux, partent vraiment — c'est ce qui fait
	 * cesser la contribution au prochain arrêté, et le texte de confirmation le dit.
	 */
	public static function delete(Response $e): void {

		// Les prix et le statut ensemble, et la lecture des prix avec eux : interrompu entre
		// les deux, le retrait laisserait une réponse encore active à qui il manque une partie
		// de ses prix, et un prix enregistré entre la lecture et l'écriture lui survivrait.
		Response::model()->beginTransaction();

		$cSuggestion = Suggestion::model()
			->select(['id'])
			->whereResponse($e)
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {
			SuggestionLib::delete($eSuggestion);
		}

		$e['status'] = Response::INACTIVE;
		$e['updatedAt'] = new \Sql('NOW()');

		self::update($e, ['status', 'updatedAt']);

		Response::model()->commit();

	}

}
?>
