<?php
namespace selling;

class Campaign extends CampaignElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
			'sourceShop' => \shop\ShopElement::getSelection(),
			'sourceGroup' => CustomerGroupElement::getSelection(),
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canCommunication();

	}

	/**
	 * Les sources dont les destinataires et la légitimité se lisent dans `amap\CampaignLib`, qui les
	 * déclare.
	 */
	public static function isAmapSource(?string $source): bool {

		return match($source) {
			NULL, Campaign::ALL, Campaign::PERIOD, Campaign::SHOP, Campaign::GROUP, Campaign::NEWSLETTER => FALSE,
			Campaign::AMAP_MEMBER, Campaign::AMAP_CONTRACT, Campaign::AMAP_DISTRIBUTION, Campaign::AMAP_LAPSED, Campaign::AMAP_POINT, Campaign::AMAP_SELECTION => TRUE
		};

	}

	/**
	 * Les envois d'une AMAP à ses adhérents, à ceux qu'elle choisit dans sa liste, aux souscripteurs
	 * d'un contrat, aux permanenciers d'une distribution et aux adhérents servis à un point de retrait
	 * (G11-16) sortent des deux limites d'envoi, par semaine et par contact (décidé le 07/10). Les
	 * contacts qui ne sont pas membres restent limités, et avec eux les adhérents dont l'adhésion n'est
	 * pas renouvelée, qui ne sont plus membres.
	 */
	public static function isLimitedSource(?string $source): bool {

		return match($source) {
			NULL, Campaign::ALL, Campaign::PERIOD, Campaign::SHOP, Campaign::GROUP, Campaign::NEWSLETTER, Campaign::AMAP_LAPSED => TRUE,
			Campaign::AMAP_MEMBER, Campaign::AMAP_CONTRACT, Campaign::AMAP_DISTRIBUTION, Campaign::AMAP_POINT, Campaign::AMAP_SELECTION => FALSE
		};

	}

	/** Les valeurs de `source` hors limite, pour les requêtes qui en écartent les campagnes. */
	public static function getUnlimitedSources(): array {
		return array_values(array_filter(Campaign::model()->getPropertyEnum('source'), fn(string $source) => self::isLimitedSource($source) === FALSE));
	}

	public function isLimited(): bool {

		$this->expects(['source']);

		return self::isLimitedSource($this['source']);

	}

	public function acceptUpdate(): bool {

		return $this['status'] === Campaign::CONFIRMED;

	}

	public function acceptDelete(): bool {

		return $this['status'] === Campaign::CONFIRMED;

	}

	public function getMinScheduledAt(string $mode = 'display'): string {

		$delay = match($mode) {
			'display' => 2,
			'check' => 1
		};

		if($this->exists()) {
			return date('Y-m-d H:00:00', strtotime($this['createdAt'].' + '.$delay.' HOUR'));
		} else {
			return date('Y-m-d H:00:00', \Clock::timestamp() + $delay * 3600);
		}

	}


	public function getMinFavoriteScheduledAt(\structure\Structure $eStructure): string {

		$min = $this->getMinScheduledAt('display');

		if($eStructure->conf(Configuration::class)['emailDefaultTime'] !== NULL) {

			$minDate = substr($min, 0, 10);
			$newMin = $minDate.' '.$eStructure->conf(Configuration::class)['emailDefaultTime'];

			if($newMin < $min) {
				return date('Y-m-d', strtotime($minDate.' + 1 DAY')).' '.$eStructure->conf(Configuration::class)['emailDefaultTime'];
			} else {
				return $newMin;
			}

		} else {
			return $min;
		}

	}

	public static function properties(\PropertyList $l): void {

		$l->property('scheduledAt')
			->addAfterCast('format', function(string &$scheduledAt): bool {
				// HTML retourne la date dans un obscur format ISO
				if($scheduledAt !== '') {
					$scheduledAt = date('Y-m-d H:i:00', strtotime($scheduledAt));
				}
				return TRUE;
			})
			->addAfterCheck('soon', function(string $scheduledAt): bool {
				return $scheduledAt >= $this->getMinScheduledAt('check');
			})
			->addAfterCheck('past', function(string $scheduledAt): bool {
				return $scheduledAt >= \Clock::datetime();
			});

		$l->property('content')
			->replaceCast(function(mixed &$value): bool {
				Campaign::model()->cast('content', $value);
				$value = new \editor\XmlLib()->fromHtml($value, ['acceptFigure' => TRUE, 'figureOnlyImage' => TRUE]);
				return TRUE;
			});

		$l->property('to')
			->addAfterCast('contacts', function(array &$to): bool {

				\mail\ContactLib::applyExport();

				$to = array_map(mb_strtolower(...), $to);
				$to = array_unique($to);

				$toVerified = \mail\Contact::model()
					->whereStructure($this['structure'])
					->whereEmail('IN', $to)
					->getColumn('email');

				if(count($toVerified) === count($to)) {
					$to = $toVerified;
					return TRUE;
				} else {
					return FALSE;
				}

			})
			->addAfterCheck('empty', function(array $to): bool {

				return count($to) > 0;

			})
			// Hors limite, la famille est une borne : on peut en retirer, jamais y ajouter, sans quoi
			// n'importe quelle adresse passerait hors limite par une campagne de contrat. À la
			// modification, les destinataires déjà programmés restent admis : un contrat qui finit ou un
			// adhérent qui part entre-temps ne rend pas la campagne immodifiable.
			->addAfterCheck('source', function(array $to): bool {

				if($this->isLimited()) {
					return TRUE;
				}

				$toAccepted = CampaignLib::getAmapEmails($this);

				if($this->exists()) {
					$toAccepted = array_merge($toAccepted, CampaignLib::getRecordedTo($this));
				}

				return array_diff($to, $toAccepted) === [];

			})
			->addAfterCheck('limitExceeded', function(array $to, \PropertyList $l): bool {

				if(
					$l->isInvalid('scheduledAt') or
					$l->isInvalid('to') or
					$this->isLimited() === FALSE
				) {
					return TRUE;
				}

				$this['toLimit'] = $this['structure']->getCampaignLimit();
				$this['toAttempt'] = CampaignLib::countScheduled($this['structure'], $this['scheduledAt'], $this) + count($to);

				return ($this['toAttempt'] <= $this['toLimit']);

			});

		// La pièce se poste par son id, rendu par le téléversement. Une pièce de la même structure qui n'a
		// pas été téléversée, celle d'une facture, d'un bon de livraison ou d'un ticket, partirait sinon
		// chez tous les destinataires de la campagne.
		$l->property('attachment')
			->addAfterCheck('owned', function(\mail\Attachment $eAttachment): bool {

				if($eAttachment->empty()) {
					return TRUE;
				}

				$this->expects(['structure']);

				// Lue dans la structure de la campagne : une pièce d'une autre n'est pas trouvée
				$eAttachment = \mail\Attachment::model()
					->select(\mail\Attachment::getSelection())
					->whereId($eAttachment['id'])
					->whereStructure($this['structure'])
					->get();

				return (
					$eAttachment->notEmpty() and
					$eAttachment['upload']
				);

			});

	}

}
?>