<?php
namespace series;

/**
 * La page ouvre la création et la modification d'une série, comme les gestes de son assolement, au rôle de
 * planification (`Series::canCreate()`, `canPlan()`), que ces routes nomment à la place du défaut du geste. Elle réserve
 * à qui gère la structure (`Series::canWrite()`, défaut des routes) la suppression, la clôture, la réouverture, la suite
 * d'une culture pérenne et la longueur d'une planche. Gérer y emporte la planification : un administrateur a tous les
 * droits de son rôle, et sous un jeton le scope `production.crops:write` que ces routes exigent lui rend le planning
 * entier (`RoleLib::buildRestricted()`).
 */
class Series_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'crops';

	public function __construct() {

		$this->list(
			'seriesList',
			[
				'?season' => Series::getValidator('season'),
				'?withCultivations' => new \FilterValidator('bool')
			]
		);

		/**
		 * Créer une série n'est pas un create ordinaire : une série n'existe pas sans ce qu'elle met en
		 * culture, et l'écran crée la série et ses cultures en un geste. Le corps porte donc, à côté des
		 * champs de la série, ses mises en culture sous `cultivations`, une par espèce, dans la forme où
		 * withCultivations les rend. SeriesLib::prepareCreate() lit, elle, la forme du formulaire, une
		 * liste par champ de conduite indexée comme les espèces (`plant[0]`, `distance[0]`...), que
		 * getCreateInput() compose. C'est du nombre des cultures que vient `plants`, colonne obligatoire
		 * qu'aucune propriété ne construit.
		 *
		 * Quand la série naît d'un itinéraire technique, `sequence` le désigne et `crop` dit, dans chaque
		 * mise en culture, de quelle espèce de l'itinéraire elle est l'exemplaire. Les interventions
		 * de l'itinéraire sont alors déroulées en tâches, et les récoltes attendues reportées.
		 * `startWeek` décale l'itinéraire entier, `startYear` (0 ou -1) dit s'il commence l'année de la
		 * série ou celle d'avant.
		 *
		 * Sans `cultivations`, le corps court laisse la route composer les cultures comme l'écran les
		 * propose, depuis l'itinéraire ou depuis `plants` (getCreateInputComposed()). Avec elles et sans
		 * itinéraire, la route compose le nom et les largeurs que le corps ne donne pas, comme depuis `plants`
		 * (SeriesLib::completeCreateInput()) : « sans itinéraire » se lit sur le corps, jamais sur un itinéraire
		 * introuvable, dont la réponse dirait sinon s'il existe ailleurs.
		 */
		$this->requestPost('series', [], function(\ApiData $data) {

			$this->validateCreateReadOnly($data);
			$this->validateSequenceScope($data);

			$fw = new \FailWatch();

			$this->checkCultivations($data->body);

			if(array_key_exists('cultivations', $data->body) === FALSE) {
				$input = $this->getCreateInputComposed($data);
			} else if(($data->body['sequence'] ?? NULL) === NULL) {
				$input = SeriesLib::completeCreateInput($this->getCreateInput($data->body), $data->eStructure);
			} else {
				$input = $this->getCreateInput($data->body);
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			// La structure est passée plutôt que relue du corps : prepareCreate() la valide sur
			// canManage(), que l'utilisateur technique de l'API ne satisfait jamais.
			$prepare = SeriesLib::prepareCreate($input, $data->eStructure);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			[$eSeries, $cCultivation] = $prepare;

			$season = ($eSeries['cycle'] === Series::PERENNIAL) ? 1 : NULL;

			$cFlow = new \Collection();
			$referenceYear = NULL;

			if($eSeries['sequence']->notEmpty()) {

				$cFlow = \sequence\FlowLib::getBySequence($eSeries['sequence'], $season, ['plant' => ['name']]);

				if($eSeries['cycle'] === Series::ANNUAL) {

					if($cFlow->notEmpty()) {

						$startYear = (int)($data->body['startYear'] ?? 0);
						$startWeek = (int)($data->body['startWeek'] ?? ($cFlow->first()['weekOnly'] ?? $cFlow->first()['weekStart'] ?? 1));

						\sequence\FlowLib::changeWeekStart($cFlow, $startWeek);

						$firstYear = ($cFlow->first()['yearOnly'] ?? $cFlow->first()['yearStart']);
						$referenceYear = $startYear + $eSeries['season'] - $firstYear;

					}

				} else {
					$referenceYear = $eSeries['season'];
				}

			}

			SeriesLib::createWithCultivations($eSeries, $cCultivation, $cFlow, $referenceYear);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			// requestPost() et non create() : ModuleApi::create() rappellerait SeriesLib::create() après
			// cette closure, et la série naîtrait deux fois. createWithCultivations() a déjà tout écrit.
			$data->e = $eSeries;

			$data->httpCode = 201;
			$data->set('id', $eSeries['id']);

			$data->pushObject(NULL, $this->getById($data));

		}, validate: ['canCreate']);
		$this->read('series/{id}');
		$this->update('series/{id}', validate: ['canPlan']);
		$this->delete('series/{id}');

		/**
		 * L'assolement d'une série se modifie par les mêmes gestes que l'écran (page/place.p.php :
		 * doAdd, doRemove, doLength, doRemoveSeries), jamais ligne à ligne : PlaceLib recalcule à chaque
		 * fois la surface et le linéaire de la série et de ses cultures. Chaque action rend la série,
		 * dont area et length disent le résultat ; le détail par planche se lit par placeList.
		 *
		 * Une série clôturée refuse ces gestes comme elle refuse un PUT (Series::acceptUpdate()).
		 */
		$this->requestPatch('series/{id}/addBeds', [
			'beds' => new \ArrayValidator(new \FilterValidator('serial'), max: 100),
			'?size' => new \FilterValidator(['int32', 'min' => 1])
		], function(\ApiData $data) {

			$this->assertOpen($data);

			$fw = new \FailWatch();

			PlaceLib::addBeds($data->e, $data->get('beds'), $data->get('?size'));

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		}, validate: ['canPlan']);

		$this->requestPatch('series/{id}/removeBeds', [
			'beds' => new \ArrayValidator(new \FilterValidator('serial'), max: 100)
		], function(\ApiData $data) {

			$this->assertOpen($data);

			$fw = new \FailWatch();

			PlaceLib::removeBeds($data->e, $data->get('beds'));

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		}, validate: ['canPlan']);

		$this->requestPatch('series/{id}/bedSize', [
			'bed' => \map\Bed::getValidator('id'),
			'size' => new \FilterValidator(['int32', 'min' => 1])
		], function(\ApiData $data) {

			$this->assertOpen($data);

			$eBed = \map\Bed::model()
				->select(['id'])
				->whereId($data->get('bed'))
				->whereStructure($data->eStructure)
				->get();

			if($eBed->empty()) {
				throw new \ApiException('Bed not found', 'not_found', 404);
			}

			$fw = new \FailWatch();

			PlaceLib::setSize($data->e, $eBed, $data->get('size'));

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->requestPatch('series/{id}/clearBeds', [], function(\ApiData $data) {

			$this->assertOpen($data);

			$fw = new \FailWatch();

			PlaceLib::clearSeries($data->e);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		}, validate: ['canPlan']);

		/**
		 * Clôturer et rouvrir, comme l'écran (doCloseCollection, doUpdateStatus) : le statut se pose
		 * par la route et non par un PUT, que Series::acceptUpdate() refuse sur une série clôturée.
		 * À la clôture, outcome et comment sont facultatifs, un champ absent gardant sa valeur ;
		 * la réouverture efface le dénouement, réservé à une série clôturée (Series::outcome.closed).
		 * La page les réserve à qui gère la structure (Series::canUpdate()).
		 */
		$this->requestPatch('series/{id}/close', [], function(\ApiData $data) {

			if($data->e->acceptClose() === FALSE) {
				throw new \ApiException('Can not close this series', 'accept_close', 412);
			}

			$fw = new \FailWatch();

			$data->e['status'] = Series::CLOSED;
			$data->e->build(array_values(array_intersect(['outcome', 'comment'], array_keys($data->body))), $data->body, new \PropertyList('update', 'api'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			SeriesLib::closeCollection(new \Collection([$data->e['id'] => $data->e]));

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->requestPatch('series/{id}/open', [], function(\ApiData $data) {

			if($data->e->acceptOpen() === FALSE) {
				throw new \ApiException('Can not open this series', 'accept_open', 412);
			}

			$fw = new \FailWatch();

			$data->e->build(['status', 'outcome'], ['status' => Series::OPEN], new \PropertyList('update', 'api'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			SeriesLib::update($data->e, ['status', 'outcome']);

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Continuer une culture pérenne sur la saison suivante, ou l'arrêter, comme les deux boutons du plan de
		 * culture (page/series.p.php, perennialContinued et perennialFinished, SeriesLib::updatePerennialContinued()
		 * et updatePerennialFinished()). La page les réserve à qui gère la structure (Series::canWrite()). Continuer
		 * crée la série de la saison suivante et la rend, en 201 ; arrêter rend la série relue.
		 *
		 * Seule une saison encore en culture se continue, vers une saison que la structure a ouverte, ou s'arrête.
		 * La seconde de deux demandes simultanées est refusée comme une saison déjà continuée, le Lib ne trouvant
		 * plus la saison en culture quand il l'écrit. Les refus sont ceux du module, en 400, avec leur message.
		 */
		$this->requestPatch('series/{id}/continue', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			if($data->e->acceptPerennialContinue() === FALSE) {
				Series::fail('perennialStatus.continue');
				throw new \ResourceApiException($fw);
			}

			$eSeriesNew = SeriesLib::updatePerennialContinued($data->e);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			// Sans fail, une série vide dit qu'une demande simultanée a continué ou arrêté la saison entre-temps.
			if($eSeriesNew->empty()) {
				Series::fail('perennialStatus.continue');
				throw new \ResourceApiException($fw);
			}

			$data->httpCode = 201;
			$data->set('id', $eSeriesNew['id']);

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->requestPatch('series/{id}/finish', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			if($data->e->acceptPerennialFinish() === FALSE) {
				Series::fail('perennialStatus.finish');
				throw new \ResourceApiException($fw);
			}

			// FALSE dit qu'une demande simultanée a continué ou arrêté la saison entre-temps.
			if(SeriesLib::updatePerennialFinished($data->e) === FALSE) {
				Series::fail('perennialStatus.finish');
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->element(
			'series\Series',
			function(\ApiData $data) {

				$properties = [
					'id',
					'name', 'season', 'use', 'mode',
					'area', 'areaTarget',
					'length', 'lengthTarget',
					'bedWidth', 'alleyWidth',
					'bedStartCalculated', 'bedStopCalculated', 'comment',
					'sequence',
					'cycle',
					'perennialLifetime', 'perennialSeason', 'perennialFirst', 'perennialStatus',
					'duplicateOf',
					'status', 'outcome'
				];

				if($data->get('?withCultivations', FALSE)) {
					$properties[] = 'cultivations';
				}

				return $properties;

			},
			[
				'cultivations' => fn(\ApiData $data, Series $e) => $data->exportCollection($e['cCultivation'])
			]
		);

	}

	/**
	 * Chaque culture porte tous les champs que prepareCreate() construit, comme un corps porte toutes
	 * ses propriétés (convertProperties()) : un champ absent est refusé sous son nom, et non par le
	 * message de l'écran, qui suppose une page à recharger. `actions` reste facultatif, une culture
	 * sans implantation datée n'en ayant pas. Dans une série créée depuis un itinéraire, une culture
	 * n'a pas de récolte attendue à donner, et désigne son espèce de l'itinéraire : un itinéraire qui
	 * n'est pas une référence est refusé par la construction de la série, et ne demande pas `crop`.
	 *
	 * Une liste de cultures qui n'en est pas une, ou une culture qui n'est pas un objet, est refusée
	 * sous `cultivations`, au lieu de l'être champ par champ ou faute d'espèce. Le début de l'itinéraire
	 * n'est lu qu'avec un itinéraire, mais une valeur qui n'est pas une semaine ou une année de la liste
	 * est refusée sans lui.
	 */
	protected function checkCultivations(array $body): void {

		if(($body['startWeek'] ?? NULL) !== NULL and (is_int($body['startWeek']) === FALSE or $body['startWeek'] < 1 or $body['startWeek'] > 52)) {
			Series::fail('startWeek.check');
		}

		if(in_array($body['startYear'] ?? NULL, [NULL, -1, 0], TRUE) === FALSE) {
			Series::fail('startYear.check');
		}

		if(array_key_exists('cultivations', $body) === FALSE) {
			return;
		}

		if(
			is_array($body['cultivations']) === FALSE or
			array_is_list($body['cultivations']) === FALSE or
			array_filter($body['cultivations'], fn($cultivation) => is_array($cultivation) === FALSE or ($cultivation !== [] and array_is_list($cultivation))) !== []
		) {
			Series::fail('cultivations.check');
			return;
		}

		$properties = ['plant', 'varietiesUnit', 'varietiesTool', 'varieties', 'distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'seedling', 'seedlingSeeds', 'yieldExpected', 'mainUnit'];

		$sequence = $body['sequence'] ?? NULL;

		if(is_int($sequence) or (is_string($sequence) and ctype_digit($sequence))) {
			$properties[] = 'crop';
		} else {
			$properties = array_merge($properties, ['harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected']);
		}

		foreach($body['cultivations'] as $cultivation) {

			foreach(array_diff($properties, array_keys($cultivation)) as $property) {
				Cultivation::fail($property.'.missing');
			}

		}

	}

	/**
	 * Les champs de la série se lisent en tête du corps, ceux des cultures dans `cultivations` et
	 * nulle part ailleurs : une liste `plant` posée en tête n'est pas lue. Un champ de culture qui
	 * porte le nom d'un champ de la série (`season`, que withCultivations rend) est écarté, la série le
	 * donnant déjà. Sans culture, prepareCreate() refuse la série par `Series::plantsCheck`, après en
	 * avoir construit les champs.
	 *
	 * prepareCreate() lit les cultures dans les listes parallèles du formulaire (`plant[0]`,
	 * `distance[0]`...) : chaque champ d'une culture y est rangé sous son index. `perennialLifetime`
	 * s'ajoute aux champs de la série, que prepareCreate() construit après les cultures, comme l'écran.
	 */
	protected function getCreateInput(array $body): array {

		$propertiesSeries = array_merge(SeriesLib::getPropertiesCreate('api'), ['perennialLifetime']);

		$input = array_intersect_key($body, array_flip($propertiesSeries));

		$cultivations = is_array($body['cultivations'] ?? NULL) ? array_values($body['cultivations']) : [];

		foreach($cultivations as $index => $cultivation) {

			$cultivation = (array)$cultivation;

			// `actionsTools` est la frise du formulaire, pas un champ de l'API : le matériel d'une intervention s'écrit par sa propre route
			foreach(array_diff(array_keys($cultivation), $propertiesSeries, ['actionsTools']) as $property) {

				$input[$property][$index] = ($property === 'varieties')
					? Cultivation_0_1betaApi::getVarietiesInput($cultivation['varieties'], $cultivation)
					: $cultivation[$property];

			}

		}

		return $input;

	}

	/**
	 * Le corps court d'une série, sans `cultivations` : les cultures se composent comme l'écran les propose, depuis
	 * l'itinéraire `sequence` ou depuis la liste d'espèces `plants`, jamais les deux ; le droit de lire l'itinéraire est
	 * déjà vérifié (validateSequenceScope()). Sans l'un ni l'autre, la série reste sans culture, et
	 * prepareCreate() la refuse.
	 */
	protected function getCreateInputComposed(\ApiData $data): array {

		$input = $this->getCreateInput($data->body);

		$sequence = $input['sequence'] ?? NULL;
		$plants = $data->body['plants'] ?? NULL;

		if($sequence !== NULL and $plants !== NULL) {
			Series::fail('plantsSequence');
			return $input;
		}

		if($sequence !== NULL) {
			return SeriesLib::getCreateInputFromSequence($input, $data->eStructure) ?? $input;
		}

		if($plants !== NULL) {
			return SeriesLib::getCreateInputFromPlants($input, $plants, $data->eStructure) ?? $input;
		}

		return $input;

	}

	/**
	 * La modification (`PUT series/{id}`, corps entier ou `properties`) demande de lire les itinéraires dès que le
	 * corps en nomme un, comme la création : relier la série à un itinéraire relit ses espèces (SeriesLib::update()),
	 * et la réponse dirait si l'identifiant est un itinéraire de la structure. ModuleApi::update() lit cette liste
	 * avant de construire la série, donc avant toute lecture de l'itinéraire : la garde se pose ici.
	 */
	#[\Override]
	public function getPropertiesUpdate(\ApiData $data): \Closure {

		$this->validateSequenceScope($data);

		return parent::getPropertiesUpdate($data);

	}

	/**
	 * Une série tirée d'un itinéraire en recopie la conduite et en déroule les interventions, que la clé lit ensuite
	 * dans la série : la créer ou la relier à un itinéraire demande donc de lire les itinéraires, avant toute lecture
	 * de l'itinéraire. Le message reprend celui de la vérification des scopes de la route.
	 */
	protected function validateSequenceScope(\ApiData $data): void {

		if(
			($data->body['sequence'] ?? NULL) !== NULL and
			$data->hasScope('production.sequence:read') === FALSE
		) {
			throw new \ApiException('Scope \'production.sequence:read\' is required', 'scope_not_allowed', 403, ['scope' => 'production.sequence:read']);
		}

	}

	protected function assertOpen(\ApiData $data): void {

		if($data->e->acceptUpdate() === FALSE) {
			throw new \ApiException('Can not change the beds of a closed series', 'accept_update', 412);
		}

	}

	public function getList(\ApiData $data): SeriesModel {

		return $this->getNewModel($data)
			->select([
				'cCultivation' => Cultivation::model()
					->select(Cultivation::getSelection())
					->sort('id')
					->delegateCollection('series')
			], if: $data->get('?withCultivations', FALSE))
			->whereSeason(fn() => $data->get('season'), if: $data->exists('season'));

	}

	public function getNewModel(\ApiData $data): SeriesModel {

		return new \series\SeriesModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Series {

		return new \series\Series([
			'structure' => $data->eStructure
		]);

	}

}
?>
