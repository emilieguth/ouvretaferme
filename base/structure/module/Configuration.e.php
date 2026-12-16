<?php
namespace structure;

class Configuration extends ConfigurationElement {

	public static function getSelection(): array {

		return Configuration::model()->getProperties();

	}

	public function acceptUpdateVat(): bool {

		return (
			$this['structure']->acceptVat() and
			$this['structure']->isCountryVatAllowed()
		);

	}

	/**
	 * Une structure redevable de la TVA émet ses factures électroniques sous son numéro (BT-31) : sans lui, le
	 * SIREN part à sa place (BT-32) et la plateforme agréée refuse la facture.
	 */
	public function isVatNumberMissing(): bool {
		return ($this['hasVat'] === TRUE and $this['vatNumber'] === NULL);
	}

	/** Le numéro de TVA se ferme avec l'identité légale (`StructureSetting::$legalOpen`). */
	public function acceptUpdateVatNumber(): bool {
		return StructureSetting::$legalOpen;
	}

	/**
	 * L'assujettissement à la TVA est-il hors de portée de la validation en cours ?
	 *
	 * À la création il arrive forcément dans le même POST. À la mise à jour, un formulaire ciblé
	 * peut ne poster que la fréquence et l'exigibilité — c'est alors la valeur déjà enregistrée qui
	 * fait foi. S'en tenir à isBuilt() rendait les contrôles inertes dès que hasVat n'était pas
	 * reposté, et une fréquence nulle passait.
	 */
	private static function hasNoVat(\PropertyList $l, Configuration $e): bool {

		return ($l->isBuilt('hasVat') === FALSE and $e->exists() === FALSE);

	}

	/**
	 * Un changement de redevabilité ou d'exigibilité s'inscrit dans l'historique quand une date d'effet l'accompagne et
	 * que sa valeur diffère de celle en vigueur à cette date : la déclaration de résultat, le régime de TVA de
	 * l'exercice et l'écran des déclarations changent le réglage sans poster de date, et ne le datent pas. La valeur
	 * en vigueur se lit dans l'historique et non dans le réglage, qui ne dit que celle du jour : sans quoi « redevable au
	 * 01/01 » puis « non redevable au 01/04 », saisis d'une structure non redevable aujourd'hui, ne s'écrirait pas. Un
	 * choix d'après qui dit une autre valeur fait aussi un changement, que celui-ci remplace. Une exigibilité qui n'avait
	 * encore jamais été choisie n'ouvre pas d'historique.
	 */
	public static function isHistoryChange(Structure $eStructure, string $field, mixed $value, mixed $valueCurrent, mixed $effectiveAt): bool {

		if(
			$effectiveAt === NULL or
			($field === 'vatChargeability' and $valueCurrent === NULL)
		) {
			return FALSE;
		}

		// Une date illisible, ou un tableau d'un POST forgé, se refuse à l'écriture de l'historique
		// (ConfigurationLib::update()) : la comparaison se fait au jour
		if(
			is_string($effectiveAt) === FALSE or
			\util\DateLib::isValid($effectiveAt) === FALSE
		) {
			return ($value !== $valueCurrent);
		}

		$cConfigurationHistory = ConfigurationHistoryLib::getByField($eStructure, $field);

		// Une valeur égale à celle de sa date change encore l'historique quand elle remplace un choix d'après qui en dit une
		// autre (ConfigurationHistoryLib::overwriteReplaced()). Un « non renseigné » d'après borne une période d'exercice
		// (createForPeriod()) et ne compte pas pour une autre valeur
		return (
			$value !== ConfigurationLib::getValueByDate($eStructure, $field, $valueCurrent, $effectiveAt, $cConfigurationHistory) or
			$cConfigurationHistory->find(fn(ConfigurationHistory $e) => (
				$e['effectiveAt'] >= $effectiveAt and
				$e['value'][$field] !== NULL and
				$e['value'][$field] !== $value
			))->notEmpty()
		);

	}

	/**
	 * Un changement à venir ne s'écrit que dans l'historique, et se compare à la redevabilité d'aujourd'hui : une
	 * structure qui n'a pas encore dit si elle est redevable ne programme pas la suite avant d'avoir répondu.
	 */
	private static function checkFutureAnswered(\PropertyList $l, Configuration $e): bool {

		$effectiveAt = $l->input['hasVatEffectiveAt'] ?? NULL;

		return (
			$e->exists() === FALSE or
			$e['hasVatOld'] !== NULL or
			is_string($effectiveAt) === FALSE or
			\util\DateLib::isValid($effectiveAt) === FALSE or
			$effectiveAt <= \Clock::date()
		);

	}

	/**
	 * Le premier jour du récapitulatif mensuel ne sert qu'au récapitulatif, qui n'existe qu'avec le suivi RH.
	 */
	public function acceptUpdatePeriod(): bool {

		$this->expects(['structure']);
		return $this['structure']->acceptHr();

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Écrire les réglages revient à qui gère, comme les lire. Le droit se dit ici plutôt que par le défaut
	 * d'`Element`, qui fait suivre l'écriture à la lecture : l'API le juge sous ce nom
	 * (`ModuleApi::validateGesture()`), et une lecture ouverte un jour à l'équipe n'ouvrirait pas l'écriture.
	 */
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Un changement daté sur une entrée de l'historique ou avant elle la remplace (ConfigurationLib::update()),
	 * et l'écran a montré ce qui disparaît avec une case à cocher : l'envoi se refuse sans elle, le POST étant
	 * contournable. L'entrée est le POST brut, comme dans update() qui la lit par POST() : une date absente ou
	 * illisible laisse passer, update() la refusant ensuite.
	 */
	private static function checkHistoryConfirmed(\PropertyList $l, Configuration $e, string $field, mixed $value): bool {

		// L'historique ne s'écrit qu'à la mise à jour d'une configuration
		if($e->exists() === FALSE) {
			return TRUE;
		}

		$effectiveAt = $l->input[$field.'EffectiveAt'] ?? NULL;

		if(
			is_string($effectiveAt) === FALSE or // Un POST forgé peut l'envoyer en tableau
			\util\DateLib::isValid($effectiveAt) === FALSE or
			self::isHistoryChange($e['structure'], $field, $value, $e[$field.'Old'], $effectiveAt) === FALSE
		) {
			return TRUE;
		}

		if(
			ConfigurationHistoryLib::getReplaced($e['structure'], $field, $effectiveAt)->notEmpty() and
			($l->input[$field.'HistoryConfirmed'] ?? NULL) !== '1'
		) {
			throw new \FailException('structure\Configuration::'.$field.'.historyConfirmed', [], $field.'HistoryConfirmed');
		}

		return TRUE;

	}

	public static function properties(\PropertyList $l): void {

		$l->property('vatNumber')
			->replaceCheck(function(?string &$vat): bool {

				// Une structure redevable émet ses factures sous son numéro : il est exigé dès qu'elle se déclare redevable
				if(
					$vat === NULL and
					($this['hasVat'] ?? NULL) === TRUE and
					($this['structure']->isFrance() or $this['structure']->isBelgium())
				) {
					// Sans message dans AlertUi : le champ vide marqué en rouge suffit à dire ce qui manque (décidé le 2026-12-02)
					\Fail::log('Configuration::vatNumber.required');
					return TRUE;
				}

				return \structure\Structure::checkVatNumber('structure\Configuration', $this['structure'], $vat, POST('isFromInvoicing', 'bool', FALSE) === FALSE);

			});

		$l->property('hasVat')
			->addAfterCast('old', function(): bool {

				if($this->exists()) {
					$this['hasVatOld'] = $this['hasVat'];
				}

				return TRUE;

			})
			->addAfterCheck('required', fn(?bool $hasVat): bool => $hasVat !== NULL)
			->addAfterCheck('futureUnanswered', fn(?bool $hasVat, \PropertyList $l): bool => self::checkFutureAnswered($l, $this))
			->addAfterCheck('historyConfirmed', fn(?bool $hasVat, \PropertyList $l): bool => self::checkHistoryConfirmed($l, $this, 'hasVat', $hasVat));

		$l->property('vatChargeability')
			->addAfterCast('old', function(): bool {

				if($this->exists()) {
					$this['vatChargeabilityOld'] = $this['vatChargeability'];
				}

				return TRUE;

			})
			->addAfterCheck('required', function(?string $vatChargeability, \PropertyList $l): bool {

				if(self::hasNoVat($l, $this) or ($this['hasVat'] ?? NULL) === FALSE) {
					return TRUE;
				}

				return in_array($vatChargeability, Configuration::model()->getPropertyEnum('vatChargeability'));
			})
			->addAfterCheck('historyConfirmed', fn(?string $vatChargeability, \PropertyList $l): bool => self::checkHistoryConfirmed($l, $this, 'vatChargeability', $vatChargeability));

		$l->property('vatDebitsOption')
			->addAfterCheck('checkConsistency', function(?bool $vatDebitsOption): bool {

				if(($this['vatChargeability'] ?? NULL) === NULL) {
					return TRUE;
				}

				if($this['vatChargeability'] === Configuration::CASH) {
					return $vatDebitsOption === FALSE;
				}

				return is_bool($vatDebitsOption);

			});

		$l->property('reconciliationDifferenceAmountMax')
			->addAfterCheck('value', function(?int $amount) {

				return ($amount === NULL or ($amount >= 0 and $amount <= \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC));

			});

	}

}
?>
