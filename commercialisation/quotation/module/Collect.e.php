<?php
namespace quotation;

class Collect extends CollectElement {

	public function canRead(): bool {
		return TRUE;
	}

	public static function properties(\PropertyList $l): void {

		$l->property('endsAt')
			->addAfterCheck('future', function(string $endsAt): bool {

				return $endsAt > \Clock::date();

			});

		$l->property('departments')
			->addAfterCast('default', function(?array &$departments): bool {

				// Aucune case cochée ne poste rien, et c'est le périmètre le plus large : la liste
				// vide ne filtre pas.
				$departments ??= [];

				return TRUE;

			})
			->addAfterCheck('unknown', function(array $departments): bool {

				return (array_diff($departments, QuotationSetting::getDepartments()) === []);

			});

		$l->property('organic')
			->addAfterCast('default', function(?string &$organic): bool {

				// Un choix non posté vise toutes les fermes, le périmètre le plus large, comme une
				// liste de départements vide.
				$organic ??= Collect::ALL;

				return TRUE;

			});

		// NULL est réservé aux collectes gelées avant les deux variantes : un choix posté le refuse.
		$l->property('outside')
			->addAfterCheck('required', fn(?bool $outside): bool => $outside !== NULL);

		// Les trois réglages ne sont nullables que pour les collectes gelées avant que leurs réponses
		// ne soient conservées, qui ne se reconstruisent pas : un réglage posté vide est refusé.
		$l->property('minimum')->required();

		$l->property('trimLow')->required();

		$l->property('trimHigh')->required();

		// La règle des deux facteurs du réseau (`structure\Community::properties()`) : ils s'éteignent
		// ensemble, NULL des deux côtés.
		$l->property('ratioHigh')
			->addAfterCheck('paired', function(?float $ratio, \PropertyList $l): bool {

				return (($ratio === NULL) === self::isRatioEmpty($this, $l, 'ratioLow'));

			});

		$l->property('ratioLow')
			->addAfterCheck('paired', function(?float $ratio, \PropertyList $l): bool {

				// Construits ensemble, l'étape de ratioHigh a déjà jugé la paire dans les deux sens :
				// la rejouer ici lèverait deux fois le même refus.
				if($l->hasProperty('ratioHigh')) {
					return TRUE;
				}

				return (($ratio === NULL) === ($this['ratioHigh'] === NULL));

			});

	}

	/**
	 * Lu dans l'entrée dès que l'opposé est du build : il n'est pas encore posé sur l'élément quand
	 * la chaîne de sa jumelle s'achève, `build()` construisant les propriétés en série. Une chaîne
	 * vide y vaut absent, le cast n'ayant pas tourné sur cette clé.
	 */
	private static function isRatioEmpty(Collect $eCollect, \PropertyList $l, string $property): bool {

		if($l->hasProperty($property) === FALSE) {
			return ($eCollect[$property] === NULL);
		}

		return (($l->input[$property] ?? '') === '');

	}

	/**
	 * Sans `0`, `o`, `1`, `l` ni `i` : l'adresse d'une collecte se recopie aussi à la main, depuis
	 * une affiche ou un courrier, et ces cinq signes se lisent l'un pour l'autre.
	 */
	const HASH_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

	public function getNewHash(): string {

		$hash = '';

		for($position = 0; $position < 5; $position++) {
			$hash .= self::HASH_ALPHABET[random_int(0, strlen(self::HASH_ALPHABET) - 1)];
		}

		return $hash;

	}

	public function isOpen(): bool {

		$this->expects(['endsAt', 'closedAt']);

		return ($this['closedAt'] === NULL and $this['endsAt'] >= \Clock::date());

	}

	/**
	 * La date à laquelle les prix de la collecte se lisent : le jour de sa clôture si elle a été
	 * close avant terme, son échéance sinon.
	 */
	public function getValuationDate(): string {

		$this->expects(['endsAt', 'closedAt']);

		return ($this['closedAt'] === NULL) ? $this['endsAt'] : mb_substr($this['closedAt'], 0, 10);

	}

	public function isRequested(): bool {

		$this->expects(['requestedAt']);

		return ($this['requestedAt'] !== NULL);

	}

	public function acceptRequest(): bool {
		return ($this->isOpen() and $this->isRequested() === FALSE);
	}

	public function acceptRemind(): bool {
		return ($this->isOpen() and $this->isRequested());
	}

	public function acceptClose(): bool {
		return $this->isOpen();
	}

	public function acceptInvite(): bool {
		return $this->isOpen();
	}

	/**
	 * Une ferme ne saisit ses prix pour un réseau que dans une collecte ouverte : le formulaire
	 * public et ses deux écritures posent cette seule question.
	 */
	public function acceptResponse(): bool {
		return $this->isOpen();
	}

	/**
	 * Une collecte terminée reste supprimable `DELETE_DAYS` jours après sa date d'évaluation, le jour
	 * de sa fin, et plus ensuite (décidé le 2026-12-01). Une collecte en cours l'est toujours.
	 */
	const DELETE_DAYS = 60;

	public function acceptDelete(): bool {

		if($this->isOpen()) {
			return TRUE;
		}

		$limit = date('Y-m-d', \Clock::shift('-'.self::DELETE_DAYS.' days'));

		return ($this->getValuationDate() > $limit);

	}

	public function isReported(): bool {

		$this->expects(['reportedAt']);

		return ($this['reportedAt'] !== NULL);

	}

	/**
	 * Aucun prix ne se calcule, ne se montre ni ne s'exporte avant la fin de la collecte (décidé le
	 * 2026-10-29) : chaque réponse qui arrive déplacerait ceux qu'on aurait déjà lus.
	 */
	public function acceptPrices(): bool {
		return ($this->isOpen() === FALSE);
	}

	public function acceptReport(): bool {
		return ($this->isOpen() === FALSE);
	}

	public function acceptSendReport(): bool {

		$this->expects(['published']);

		return ($this->acceptReport() and $this['published']);

	}

	/**
	 * Le mot part avec le relevé, dans le message et dans le PDF : il ne s'écrit donc pas avant
	 * que le relevé puisse partir, et plus une fois qu'il est parti, le corriger alors ne
	 * changeant que ce que lisent les fermes servies ensuite.
	 */
	public function acceptWord(): bool {
		return ($this->acceptSendReport() and $this->isReported() === FALSE);
	}

	/**
	 * Le gel de la nuit mesure `answered` sur la fenêtre d'une collecte terminée : déplacer
	 * cette fenêtre après coup rendrait le décompte faux sans le recalculer.
	 */
	public function acceptUpdate(): bool {
		return $this->isOpen();
	}

	public function isFrozen(): bool {

		$this->expects(['answered']);

		return ($this['answered'] !== NULL);

	}

	/**
	 * Ses fermes membres sont celles de `CollectStructure`, posées sur `arrested` par la lecture
	 * qui pose le périmètre, et non plus les fermes rattachées au groupe.
	 */
	public function isArrested(): bool {

		$this->expects(['arrestedAt']);

		return ($this['arrestedAt'] !== NULL);

	}

	public function isOutside(): bool {

		$this->expects(['outside']);

		return ($this['outside'] === TRUE);

	}

	/**
	 * Le premier jour où les prix peuvent paraitre : l'arrêté de la date d'évaluation s'écrit à
	 * 04 h 20, `REFERENCE_DELAY` jours après elle, et le gel de 00 h 05 ne le trouve que la nuit
	 * suivante.
	 */
	public function getPricesDate(): string {
		return date('Y-m-d', strtotime($this->getValuationDate().' + '.(QuotationSetting::REFERENCE_DELAY + 1).' days'));
	}

	/**
	 * La date est passée sans gel : un arrêté manque, et elle ne promet plus rien.
	 */
	public function isPricesLate(): bool {
		return ($this->getPricesDate() <= \Clock::date());
	}

	/**
	 * Seul le gel dit s'il y a des prix : il calcule sur tout prix valide à la date d'évaluation, sans
	 * regarder qui a répondu à cette collecte, et le décompte des réponses n'en préjuge pas.
	 */
	public function isPricesPending(): bool {
		return ($this->isFrozen() === FALSE);
	}

	/**
	 * Le relevé se règle et se reconstruit de la fin de la collecte à son envoi : les documents
	 * partis ne doivent pas différer de la page. `reportedAt` ne se posant qu'au dernier message
	 * (`CommunityLib::sendReport()`), c'est le premier message parti qui ferme
	 * (`CommunityMailLib::getReported()`), lu dans `report`.
	 *
	 * Une collecte gelée sans réglages l'a été avant que ses réponses ne soient conservées : il n'y
	 * a plus rien sur quoi reconstruire.
	 */
	public function acceptRebuild(): bool {

		return (
			$this->acceptReport() and
			$this->isReportStarted() === FALSE and
			$this->isRebuildable()
		);

	}

	/**
	 * Une ferme s'exclut des relevés de la collecte jusqu'à l'envoi du relevé, pour la même raison que
	 * celle qui ferme la reconstruction : les documents partis ne doivent pas différer de la page. Une
	 * collecte gelée sans réponses conservées ne se reconstruirait pas sans elle.
	 */
	public function acceptExclude(): bool {

		return (
			$this->isReportStarted() === FALSE and
			$this->isRebuildable()
		);

	}

	/**
	 * Le réseau a-t-il exclu de la collecte au moins une ferme ou une réponse sans compte.
	 */
	public function hasExclusions(): bool {

		$this->expects(['excluded']);

		return ($this['excluded']['structure'] !== [] or $this['excluded']['response'] !== []);

	}

	public function isReportStarted(): bool {

		$this->expects(['report']);

		return ($this->isReported() or $this['report']['sent'] > 0);

	}

	/**
	 * Le seuil du relevé, celui du réseau tant que la collecte n'a pas le sien : pas encore gelée sans
	 * réglage posé, ou gelée avant que ses réponses ne soient conservées.
	 */
	public function getMinimum(\structure\Community $eCommunity): int {

		$this->expects(['minimum']);

		return ($this['minimum'] === NULL) ? $eCommunity['quotationMinimum'] : $this['minimum'];

	}

	public function isRebuildable(): bool {

		$this->expects(['minimum']);

		return ($this->isFrozen() === FALSE or $this['minimum'] !== NULL);

	}

	/**
	 * Le relevé a été construit avec des réglages posés pour cette collecte, et non avec ceux que le
	 * gel a repris du réseau.
	 */
	public function isRebuilt(): bool {

		$this->expects(['rebuilt']);

		return $this['rebuilt'];

	}

	public function acceptFreeze(): bool {

		$this->expects(['answered']);

		return ($this->isOpen() === FALSE and $this['answered'] === NULL);

	}

}
?>
