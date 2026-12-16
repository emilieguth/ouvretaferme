<?php
namespace series;

class Series extends SeriesElement {

	public function getBedStart(): ?string {

		if($this['bedStartCalculated'] !== NULL) {
			return $this->calculatedBed($this['bedStartCalculated'], 1);
		} else {
			return NULL;
		}

	}

	public function getBedStop(): ?string {

		if($this['bedStopCalculated'] !== NULL) {
			return $this->calculatedBed($this['bedStopCalculated'], 7);
		} else {
			return NULL;
		}

	}

	/**
	 * Le lundi où la série prend sa planche et le dimanche où elle la rend, ou deux `NULL` : une série
	 * dont un seul bout se date occuperait sa planche sans fin, ce qui se lirait comme une culture en
	 * place toute l'année. Deux `NULL` aussi quand le premier bout tombe après le second : une pérenne
	 * dont la fin calculée précède la saison, ou dont la plantation calculée la suit.
	 *
	 * Une série pérenne déjà installée tient sa planche dès le lundi de la semaine 1 de la saison, et
	 * jusqu'au dimanche de sa dernière semaine tant qu'elle n'a pas atteint sa durée de vie : sa
	 * semaine calculée ne compte que pour le bout que la saison ne borne pas. La dernière semaine est
	 * celle du 28 décembre, la 52 ou la 53 selon l'année, pour que deux saisons se touchent sans trou.
	 */
	public function getBedDates(int $season): array {

		$this->expects(['season', 'cycle', 'perennialSeason', 'perennialLifetime', 'bedStartCalculated', 'bedStopCalculated']);

		$perennial = ($this['cycle'] === Series::PERENNIAL);
		$installed = ($perennial and $this['perennialSeason'] > 1);
		$continued = ($perennial and ($this['perennialLifetime'] === NULL or $this['perennialSeason'] < $this['perennialLifetime']));

		if(
			($installed === FALSE and $this['bedStartCalculated'] === NULL) or
			($continued === FALSE and $this['bedStopCalculated'] === NULL)
		) {
			return [NULL, NULL];
		}

		$start = $installed ? week_date_day($season.'-W01', 1) : $this->getBedStart();
		$stop = $continued ? week_date_ends(toWeek($season.'-12-28')) : $this->getBedStop();

		if($start > $stop) {
			return [NULL, NULL];
		}

		return [$start, $stop];

	}

	/**
	 * La série tient-elle sa planche le jour `$date` de la saison `$season` (`getBedDates()`) ? Une série sans dates est
	 * en place, rien ne la disant finie ni à venir ; une série clôturée ne l'est plus.
	 */
	public function isInPlace(int $season, string $date): bool {

		$this->expects(['status']);

		if($this['status'] === Series::CLOSED) {
			return FALSE;
		}

		[$start, $stop] = $this->getBedDates($season);

		return (
			($start === NULL or $start <= $date) and
			($stop === NULL or $stop >= $date)
		);

	}

	private function calculatedBed(?int $value, int $day) {

		if($value === NULL) {
			return '';
		}

		// La semaine calculée vaut « semaine ISO + (année ISO - saison) × 100 » : les centaines
		// portent l'écart d'années, arrondi vers le bas pour qu'une semaine reste entre 1 et 53
		// quand l'écart est négatif (-157 est la semaine 43 de la saison moins deux).
		$year = (int)floor($value / 100);

		return week_date_day(($this['season'] + $year).'-W'.sprintf('%02d', $value - $year * 100), $day);

	}

	public function canRead(): bool {
		$this->expects(['structure']);
		return $this['structure']->canRead();
	}

	public function canWrite(): bool {
		$this->expects(['structure']);
		return $this['structure']->canManage();
	}

	// Créer une série est ouvert au rôle de planification entier, comme l'écriture d'une culture (décidé le
	// 2026-11-29). Clôturer, dupliquer, exporter et supprimer une série restent à qui gère la structure.
	public function canCreate(): bool {
		$this->expects(['structure']);
		return $this['structure']->canPlanning();
	}

	// La saison que demande la frise de la création s'ajoute à la structure pour qui crée la série, même sans gérer la
	// structure (décidé le 2026-12-06) : la série est le geste, la saison n'en est que la conséquence
	public function canAddSeason(): bool {
		return $this->canCreate();
	}

	// L'écran qui modifie la série et ses productions (series:update) suit la création, et pour la même raison :
	// une production s'y écrit, et l'écriture d'une culture est ouverte à la planification
	public function canPlan(): bool {
		return $this->canCreate();
	}

	public function isTargeted(): bool {

		$this->expects(['use', 'length', 'lengthTarget', 'area', 'areaTarget']);

		switch($this['use']) {

			case Series::BED :
				return ($this['length'] === NULL and $this['lengthTarget'] !== NULL);

			case Series::BLOCK :
				return ($this['area'] === NULL and $this['areaTarget'] !== NULL);

		}

	}

	/**
	 * La surface placée, ou la surface prévue d'une série qui n'est pas encore placée : un ordre de
	 * grandeur plutôt que rien, pour ce qui s'y rapporte (surface traitée, quantité de produit).
	 */
	public function getAreaOrTarget(): ?int {

		$this->expects(['area', 'areaTarget']);

		return $this['area'] ?? $this['areaTarget'];

	}

	public function isAnnual(): bool {

		$this->expects(['cycle']);

		return ($this['cycle'] === Series::ANNUAL);

	}

	public function isPerennial(): bool {

		$this->expects(['cycle']);

		return ($this['cycle'] === Series::PERENNIAL);

	}

	public function isOpen(): bool {

		$this->expects(['status']);

		return ($this['status'] === Series::OPEN);

	}

	public function isClosed(): bool {

		$this->expects(['status']);

		return ($this['status'] === Series::CLOSED);

	}

	/**
	 * Le nom ne dit que l'espèce `$ePlant`, numéro mis à part : celui que la création donne à une série d'une seule
	 * production (`SeriesLib::buildDefaultName()`). Un nom choisi par l'utilisateur, ou celui d'une série à plusieurs
	 * productions, dit autre chose.
	 */
	public function isNamedAfter(\plant\Plant $ePlant): bool {

		$this->expects(['name']);
		$ePlant->expects(['name']);

		return (SeriesLib::getBareName($this['name']) === $ePlant['name']);

	}

	public function acceptStatus(): bool {

		return $this->isAnnual();

	}

	public function acceptOpen(): bool {

		return $this->isClosed();

	}

	public function acceptClose(): bool {

		return (
			$this->acceptStatus() and
			$this->isOpen()
		);

	}

	// Une pérenne se duplique comme une annuelle, dans l'année de la culture choisie (SeriesLib::duplicateCollection()).
	public function acceptDuplicate(): bool {
		return TRUE;
	}

	// Une pérenne ne se duplique que depuis le menu de sa série : par la sélection du plan de culture, elle serait
	// copiée d'une saison sur l'autre au lieu d'être continuée (décidé le 2026-11-29).
	public function acceptDuplicateCollection(): bool {
		return $this->isAnnual();
	}

	// Seule la saison en culture d'une pérenne se continue sur la suivante ou s'arrête : une saison déjà
	// continuée a sa suite, une culture arrêtée n'en aura plus (SeriesLib::updatePerennialContinued()).
	// La suite s'écrit sans build(), donc la saison suivante se vérifie ici comme Series::season.check
	// la vérifie à la création : ouverte par la structure, sans quoi le plan de culture ne l'affiche pas.
	public function acceptPerennialContinue(): bool {

		$this->expects(['perennialStatus', 'season', 'structure']);

		return (
			$this->isPerennial() and
			$this['perennialStatus'] === Series::GROWING and
			$this['structure']->conf(\map\Configuration::class)->checkSeason($this['season'] + 1)
		);

	}

	public function acceptPerennialFinish(): bool {

		$this->expects(['perennialStatus']);

		return ($this->isPerennial() and $this['perennialStatus'] === Series::GROWING);

	}

	// Un itinéraire technique créé depuis une série est toujours annuel (SequenceLib::createFromSeries()).
	public function acceptCreateSequence(): bool {
		return $this->isAnnual();
	}

	public function acceptSeason(): bool {
		return ($this->isAnnual() and $this->isOpen());
	}

	// Une série clôturée ne se modifie plus : ses interventions sont terminées, la
	// rouvrir est le passage obligé. Le statut lui-même se change, sans quoi elle
	// serait enfermée (cf. doUpdateStatus, qui ne passe pas par ce test).
	public function acceptUpdate(): bool {
		return $this->isOpen();
	}

	// L'écran qui modifie la série écrit aussi ses productions, que la structure doit accepter d'écrire
	// comme toute culture (Cultivation::acceptWrite()). Le type de producteur est lu par
	// Structure::producerType(), une fois par structure : une série d'une liste n'a que l'id de la sienne.
	public function acceptPlan(): bool {

		$this->expects(['status', 'structure']);

		return ($this->isOpen() and $this['structure']->acceptWrite());

	}

	// Une production ne s'ajoute qu'à une série dont chaque production a son implantation et sa semaine : l'écran de
	// modification cache « Ajouter une production » tant qu'il en manque une (SeriesUi::getCreateMissing())
	public function acceptAddCultivation(): bool {

		$this->expects(['cCultivation']);

		return $this['cCultivation']->find(fn(Cultivation $eCultivation) => $eCultivation->isStartMissing())->empty();

	}

	// Les liens vers l'écran de modification ne s'affichent que là où la route les accepte
	public function assertPlan(): bool {
		return ($this->acceptPlan() and $this->canPlan());
	}

	public static function validateBatch(\Collection $cSeries, \structure\Structure $eStructure = new \structure\Structure()): void {

		if($cSeries->empty()) {
			throw new \FailAction('series\Series::series.check');
		} else {

			if($eStructure->empty()) {
				$eStructure = $cSeries->first()['structure'];
			}

			$season = $cSeries->first()['season'];

			foreach($cSeries as $eSeries) {

				$eSeries->validateProperty('structure', $eStructure);
				$eSeries->validateProperty('season', $season);

			}
		}

	}

	/**
	 * La duplication par la sélection du plan de culture (`origin=plan`), ou de plusieurs séries à la fois,
	 * refuse une pérenne (acceptDuplicateCollection()). Le menu de la série en duplique une seule, sans `origin`.
	 */
	public static function validateDuplicateCollection(\Collection $cSeries, ?string $origin): void {

		if($origin !== 'plan' and $cSeries->count() === 1) {
			return;
		}

		foreach($cSeries as $eSeries) {

			if($eSeries->acceptDuplicateCollection() === FALSE) {
				throw new \FailAction('series\Series::duplicatePerennial');
			}

		}

	}

	/**
	 * Ce que jugent les objectifs, l'utilisation du sol et la longueur visée : la valeur que la liste construit avant
	 * eux (`getPropertiesCreate()`, `getPropertiesUpdate()`), sinon celle de la série, quand seul un objectif se modifie
	 * sur place. Une valeur refusée a déjà son message, l'objectif ne se juge pas.
	 */
	protected function checkTargetBuilt(\PropertyList $l, string $property): void {

		if($l->hasProperty($property)) {
			$l->skipIfNotBuilt($property);
		} else {
			$this->expects([$property]);
		}

	}

	/**
	 * Un objectif inchangé passe : le formulaire et une lecture renvoyée entière le postent avec l'utilisation du sol
	 * ou la longueur qui le rend caduc, et SeriesLib::update() l'efface alors lui-même
	 */
	protected function isTargetUnchanged(string $property, ?int $target): bool {

		return (
			isset($this['id']) and
			Series::model()
				->whereId($this['id'])
				->getValue($property) === $target
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('structure')
			->replaceCheck(function(\structure\Structure $eStructure): bool {

				return (
					$eStructure->empty() === FALSE and
					$eStructure->canManage()
				);

			});

		$l->property('season')
			->replaceCheck(function(int $season, \PropertyList $l): bool {

				if($l->for === 'update') {
					$this->expects(['season']);
					$this['oldSeason'] = $this['season'];
				}

				$eConfiguration = $this['structure']->conf(\map\Configuration::class);

				// Le formulaire de création ajoute la saison que demande sa frise (SeriesLib::createWithCultivations()), le
				// plafond se jugeant à l'étape suivante pour porter son propre message. L'API, l'import et le bac à sable
				// n'ont pas de frise : ils restent aux saisons créées
				if(
					$l->for === 'create' and
					$l->origin === 'page' and
					$season > $eConfiguration['seasonLast'] and
					$this->canAddSeason()
				) {
					return TRUE;
				}

				return $eConfiguration->checkSeason($season);

			})
			->addAfterCheck('future', function(int $season): bool {
				return ($season <= \map\Configuration::getSeasonMax());
			})
			->addAfterCheck('tasks', function(int $season, \PropertyList $l): bool {

				if($l->for !== 'update' or $season === $this['oldSeason']) {
					return TRUE;
				}

				$week = new \Sql('COALESCE(doneWeek, plannedWeek)');

				return Task::model()
					->whereSeries($this)
					->where($week.' IS NOT NULL')
					->where('ABS(CAST(SUBSTRING('.$week.', 1, 4) AS SIGNED) - '.$season.') > 1')
					->exists() === FALSE;

			});

		$l->property('status')
			->addAfterCheck('accept', function(): bool {

				return $this->acceptStatus();

			});

		$l->property('outcome')
			->addAfterCheck('closed', function(?string $outcome): bool {

				$this->expects(['status']);

				return ($outcome === NULL or $this['status'] === Series::CLOSED);

			});

		$l->property('use')
			->addAfterCast('old', function(mixed $value, \PropertyList $l): bool {

				if($l->for === 'update') {
					$this->expects(['use']);
					$this['oldUse'] = $this['use'];
				}

				return TRUE;

			});

		// Une série en planches se dimensionne par sa longueur, d'où sa surface visée se déduit (SeriesLib::create() et
		// update()), une série en surface libre par sa surface : l'écran ne propose que l'objectif de son utilisation du
		// sol, et une surface visée sans longueur sur une série en planches disparaîtrait à son premier enregistrement
		$l->property('lengthTarget')
			->addAfterCheck('block', function(?int $lengthTarget, \PropertyList $l): bool {

				$this->checkTargetBuilt($l, 'use');

				return ($lengthTarget === NULL or $this['use'] === Series::BED or $this->isTargetUnchanged('lengthTarget', $lengthTarget));

			});

		$l->property('areaTarget')
			->addAfterCheck('bed', function(?int $areaTarget, \PropertyList $l): bool {

				$this->checkTargetBuilt($l, 'use');

				if($areaTarget === NULL or $this['use'] === Series::BLOCK) {
					return TRUE;
				}

				$this->checkTargetBuilt($l, 'lengthTarget');

				return ($this['lengthTarget'] !== NULL or $this->isTargetUnchanged('areaTarget', $areaTarget));

			});

		$l->property('cycle')
			->addAfterCast('sequence', function(?string &$cycle, \PropertyList $l): bool {

				$l->expectsBuilt('sequence');

				if($this['sequence']->notEmpty()) {
					$cycle = $this['sequence']['cycle'];
				}

				return TRUE;

			});

		$l->property('sequence')
			->replaceCheck(function(\sequence\Sequence $eSequence, \PropertyList $l): bool {

				if($l->for === 'update') {
					$this['oldSequence'] = $this['sequence'];
				}

				if($eSequence->empty()) {
					return TRUE;
				}

				if(\sequence\Sequence::model()
						->select('id', 'structure', 'cycle', 'name')
						->get($eSequence) === FALSE) {
					return FALSE;
				}

				return $eSequence['structure']->is($this['structure']);

			});

		$l->property('bedWidth')
			->addAfterCast('required', function(?int &$bedWidth, \PropertyList $l): bool {

				$l->skipIfNotBuilt('use');

				if($this['use'] === Series::BLOCK) {
					$bedWidth = NULL;
				}

				if($this['use'] === Series::BED and $bedWidth === NULL) {
					return FALSE;
				}

				return TRUE;

			});

		$l->property('alleyWidth')
			->addAfterCast('use', function(?int &$alleyWidth, \PropertyList $l): bool {

				$l->skipIfNotBuilt('use');

				if($this['use'] === Series::BLOCK) {
					$alleyWidth = NULL;
				}

				return TRUE;

			});

		$l->property('perennialLifetime')
			->addAfterCast('cycle', function(?int &$lifetime): bool {

				$this->expects(['id', 'cycle']);

				if($this['cycle'] === Series::ANNUAL) {
					$lifetime = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('last', function(?int $lifetime): bool {

				$this->expects(['id', 'cycle']);

				if($this['id'] !== NULL and $this['cycle'] === Series::PERENNIAL) {
					// Il n'est pas possible de modifier la durée de vie d'une série qui est continuée dans le futur
					return ($this['perennialStatus'] !== Series::CONTINUED);
				} else {
					return TRUE;
				}

			})
			->addAfterCheck('consistency', function(?int $lifetime): bool {

				$this->expects(['id', 'cycle']);

				if($this['id'] !== NULL and $this['cycle'] === Series::PERENNIAL) {

					$this->expects(['perennialSeason']);

					if($lifetime !== NULL) {
						return ($lifetime >= $this['perennialSeason']);
					} else {
						return TRUE;
					}

				} else {
					return TRUE;
				}

			});

		// L'année de la culture où commence une pérenne dupliquée (SeriesLib::duplicateCollection())
		$l->property('perennialSeason')
			->addAfterCheck('lifetime', function(?int $perennialSeason): bool {

				$this->expects(['perennialLifetime']);

				return (
					$perennialSeason !== NULL and
					($this['perennialLifetime'] === NULL or $perennialSeason <= $this['perennialLifetime'])
				);

			});

		$l->property('taskInterval')
			->replaceCheck(function(mixed $value): bool {

				$value = (int)$value;

				['min' => $min, 'max' => $max] = SeriesSetting::DUPLICATE_INTERVAL;

				if($value >= $min and $value <= $max) {
					$this['taskInterval'] = $value;
					return TRUE;
				} else {
					return FALSE;
				}

			})
			// Plusieurs séries décalées ensemble restent dans leur saison (SeriesSetting::DUPLICATE_MANY_INTERVAL)
			->addAfterCheck('many', function(): bool {

				$this->expects(['duplicateMany', 'taskInterval']);

				if($this['duplicateMany'] === FALSE) {
					return TRUE;
				}

				['min' => $min, 'max' => $max] = SeriesSetting::DUPLICATE_MANY_INTERVAL;

				return ($this['taskInterval'] >= $min and $this['taskInterval'] <= $max);

			});

	}

}
?>
