<?php
namespace amap;

/**
 * Ce que les campagnes d'e-mails de la vente montrent des sources d'une AMAP (G9-41) : les familles
 * du panneau « Programmer une campagne », la phrase de l'écriture et la ligne de la liste. Le contrat, la
 * distribution ou le point de retrait visé est posé par `CampaignLib::getSources()` ou
 * `CampaignLib::fillSources()`.
 */
class CampaignUi {

	public static function getFamilies(\Collection $cCampaignSource): string {

		$blocks = [
			\selling\Campaign::AMAP_MEMBER => s("À destination des adhérents"),
			\selling\Campaign::AMAP_CONTRACT => s("À destination des adhérents d'un contrat"),
			\selling\Campaign::AMAP_POINT => s("À destination des adhérents d'un point de retrait"),
			\selling\Campaign::AMAP_DISTRIBUTION => s("À destination des adhérents de permanence à une distribution")
		];

		$h = '';

		foreach($blocks as $source => $title) {

			$cCampaign = $cCampaignSource->find(fn(\selling\Campaign $eCampaign) => $eCampaign['source'] === $source);

			if($cCampaign->empty()) {
				continue;
			}

			$h .= '<div class="util-block mb-2">';
				$h .= '<h3>'.$title.'</h3>';
				$h .= '<div class="campaign-list">';

					foreach($cCampaign as $eCampaign) {

						if($eCampaign['isOtherDate'] === FALSE) {
							$h .= self::getSourceButton($eCampaign);
						}

					}

					$h .= self::getOtherDates($cCampaign->find(fn(\selling\Campaign $eCampaign) => $eCampaign['isOtherDate']));

				$h .= '</div>';
			$h .= '</div>';

		}

		return $h;

	}

	private static function getOtherDates(\Collection $cCampaign): string {

		if($cCampaign->empty()) {
			return '';
		}

		$h = '<a data-dropdown="bottom-start" class="btn btn-outline-primary btn-lg dropdown-toggle">'.s("Autre date").'</a>';
		$h .= '<div class="dropdown-list">';

			foreach($cCampaign as $eCampaign) {

				$label = self::getSourceLabel($eCampaign);

				// Comme un bouton du bloc : une date dont les inscrits n'ont pas d'adresse se voit, sans
				// mener nulle part.
				if($eCampaign['recipients'] === 0) {
					$h .= '<a class="dropdown-item disabled">'.$label.'</a>';
				} else {
					$h .= '<a href="'.\selling\CampaignUi::urlCreate($eCampaign).'" class="dropdown-item">'.$label.'</a>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	public static function getOthers(\Collection $cCampaignSource): string {

		$h = '';

		foreach($cCampaignSource as $eCampaign) {

			if($eCampaign['source'] === \selling\Campaign::AMAP_LAPSED) {
				$h .= self::getSourceButton($eCampaign);
			}

		}

		return $h;

	}

	/**
	 * L'entrée de la roue d'un contrat, qui écrit à ses adhérents. Sans destinataire, elle reste
	 * visible et dit pourquoi elle ne mène nulle part.
	 */
	public static function getItem(\selling\Campaign $eCampaign, string $label, string $reason): string {

		if($eCampaign['recipients'] === 0) {

			$h = '<a class="dropdown-item disabled">';
				$h .= '<div class="util-item-label">'.$label.'</div>';
				$h .= '<div class="util-item-more">'.$reason.'</div>';
			$h .= '</a>';

			return $h;

		}

		return '<a href="'.\selling\CampaignUi::urlCreate($eCampaign).'" class="dropdown-item">'.$label.'</a>';

	}

	/**
	 * Le disque qui écrit à une famille, à côté de la fiche d'une distribution. Sans destinataire, il reste éteint à sa
	 * place et dit dessous ce qui manque.
	 */
	public static function getDisc(\selling\Campaign $eCampaign, string $label, string $reason): string {

		if($eCampaign['recipients'] === 0) {
			return \main\DesignUi::getDiscLink($label.'<span class="util-annotation">'.$reason.'</span>', 'envelope', [], disabled: TRUE);
		}

		return \main\DesignUi::getDiscLink($label, 'envelope', ['href' => \selling\CampaignUi::urlCreate($eCampaign)]);

	}

	private static function getSourceButton(\selling\Campaign $eCampaign): string {

		$label = self::getSourceLabel($eCampaign);

		// Une famille sans destinataire reste visible, pour que l'AMAP sache qu'elle existe, mais ne mène à
		// aucune page : il n'y aurait personne à qui écrire.
		if($eCampaign['recipients'] === 0) {
			return '<span class="btn btn-outline-primary btn-lg disabled">'.$label.'</span>';
		}

		return '<a href="'.\selling\CampaignUi::urlCreate($eCampaign).'" class="btn btn-outline-primary btn-lg">'.$label.'</a>';

	}

	private static function getSourceLabel(\selling\Campaign $eCampaign): string {

		$label = match($eCampaign['source']) {
			\selling\Campaign::AMAP_MEMBER => s("Tous les adhérents"),
			\selling\Campaign::AMAP_CONTRACT => encode($eCampaign['eContract']['name']),
			\selling\Campaign::AMAP_DISTRIBUTION => ucfirst(SubscriptionRequestUi::getDistributionDate($eCampaign['eDistribution'])),
			\selling\Campaign::AMAP_LAPSED => s("Les adhérents dont l'adhésion n'est pas renouvelée"),
			\selling\Campaign::AMAP_POINT => encode($eCampaign['ePoint']['name'])
		};

		return $label.' '.\main\DesignUi::getCounter($eCampaign['recipients']);

	}

	public static function getSentence(\selling\Campaign $eCampaign, int $recipients): string {

		if($recipients === 0) {

			return match($eCampaign['source']) {
				\selling\Campaign::AMAP_MEMBER => s("Aucun adhérent de l'AMAP ne peut recevoir d'e-mail."),
				\selling\Campaign::AMAP_CONTRACT => s("Aucun adhérent du contrat <u>{name}</u> ne peut recevoir d'e-mail.", ['name' => encode($eCampaign['eContract']['name'])]),
				\selling\Campaign::AMAP_DISTRIBUTION => s("Aucun adhérent de permanence à la distribution du {date} ne peut recevoir d'e-mail.", ['date' => SubscriptionRequestUi::getDistributionDate($eCampaign['eDistribution'])]),
				\selling\Campaign::AMAP_LAPSED => s("Aucun adhérent dont l'adhésion n'est pas renouvelée ne peut recevoir d'e-mail."),
				\selling\Campaign::AMAP_POINT => s("Aucun adhérent servi à <u>{name}</u> ne peut recevoir d'e-mail.", ['name' => encode($eCampaign['ePoint']['name'])]),
				\selling\Campaign::AMAP_SELECTION => s("Aucun adhérent sélectionné ne peut recevoir d'e-mail.")
			};

		}

		return match($eCampaign['source']) {
			\selling\Campaign::AMAP_MEMBER => p("Vous allez envoyer un e-mail à l'adhérent de l'AMAP.", "Vous allez envoyer un e-mail aux {value} adhérents de l'AMAP.", $recipients),
			\selling\Campaign::AMAP_CONTRACT => p("Vous allez envoyer un e-mail à l'adhérent du contrat <u>{name}</u>.", "Vous allez envoyer un e-mail aux {value} destinataires du contrat <u>{name}</u>.", $recipients, ['name' => encode($eCampaign['eContract']['name'])]),
			\selling\Campaign::AMAP_DISTRIBUTION => p("Vous allez envoyer un e-mail à l'adhérent de permanence à la distribution du {date}.", "Vous allez envoyer un e-mail aux {value} adhérents de permanence à la distribution du {date}.", $recipients, ['date' => SubscriptionRequestUi::getDistributionDate($eCampaign['eDistribution'])]),
			\selling\Campaign::AMAP_LAPSED => p("Vous allez envoyer un e-mail à l'adhérent dont l'adhésion n'est pas renouvelée.", "Vous allez envoyer un e-mail aux {value} adhérents dont l'adhésion n'est pas renouvelée.", $recipients),
			\selling\Campaign::AMAP_POINT => p("Vous allez envoyer un e-mail à l'adhérent servi à <u>{name}</u>.", "Vous allez envoyer un e-mail aux {value} adhérents servis à <u>{name}</u>.", $recipients, ['name' => encode($eCampaign['ePoint']['name'])]),
			\selling\Campaign::AMAP_SELECTION => p("Vous allez envoyer un e-mail à l'adhérent sélectionné.", "Vous allez envoyer un e-mail aux {value} adhérents sélectionnés.", $recipients)
		};

	}

	public static function getAnnotation(\selling\Campaign $eCampaign): string {

		return match($eCampaign['source']) {
			\selling\Campaign::AMAP_MEMBER => s("Pour tous les adhérents"),
			\selling\Campaign::AMAP_CONTRACT => $eCampaign['eContract']->empty() ?
				s("Pour les adhérents d'un contrat supprimé") :
				s("Pour les adhérents du contrat {name}", ['name' => encode($eCampaign['eContract']['name'])]),
			\selling\Campaign::AMAP_DISTRIBUTION => $eCampaign['eDistribution']->empty() ?
				s("Pour les adhérents de permanence à une distribution supprimée") :
				s("Pour les adhérents de permanence à la distribution du {date}", ['date' => SubscriptionRequestUi::getDistributionDate($eCampaign['eDistribution'])]),
			\selling\Campaign::AMAP_LAPSED => s("Pour les adhérents dont l'adhésion n'est pas renouvelée"),
			\selling\Campaign::AMAP_POINT => $eCampaign['ePoint']->empty() ?
				s("Pour les adhérents d'un point de retrait supprimé") :
				s("Pour les adhérents servis à {name}", ['name' => encode($eCampaign['ePoint']['name'])]),
			\selling\Campaign::AMAP_SELECTION => s("Pour une sélection d'adhérents")
		};

	}

}
?>
