<?php
namespace amap;

/**
 * Ce que le site internet d'une AMAP publie d'elle : ses producteurs, son calendrier, l'accès à son
 * formulaire d'adhésion, et les panneaux qui montrent au bureau comment les poser.
 *
 * Le markup vit dans le package qui porte la donnée, comme `@shop` que `shop\ShopUi` rend. La feuille,
 * elle, appartient à la famille des widgets de `website` et n'est chargée par aucune page de site tant
 * qu'un widget ne la demande pas : d'où l'appel en tête de chaque rendu, sur la forme de
 * `shop\WidgetUi::getShop()`.
 */
class WidgetUi {

	/**
	 * Les panneaux qui montrent au bureau d'une AMAP comment poser chaque widget sur son site, dans le menu de
	 * gestion du site.
	 */
	public function getManageLinks(\website\Website $eWebsite): string {

		if($eWebsite['structure']->isAmap() === FALSE) {
			return '';
		}

		$h = '<div class="dropdown-subtitle">'.s("Intégrer l'AMAP sur le site internet").'</div>';
		$h .= '<a href="/amap/website:producers?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'" class="dropdown-item">'.\Asset::icon('arrow-right').' '.s("Liste des producteurs").'</a>';
		$h .= '<a href="/amap/website:distributions?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'" class="dropdown-item">'.\Asset::icon('arrow-right').' '.s("Calendrier des distributions").'</a>';
		$h .= '<a href="/amap/website:membership?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'" class="dropdown-item">'.\Asset::icon('arrow-right').' '.s("Bouton d'adhésion").'</a>';

		return $h;

	}

	public function getProducers(\Collection $cProducer, int $total = 0): string {

		\Asset::css('website', 'widget.css');

		if($cProducer->empty()) {
			return '<p>'.s("Aucun producteur ne nous livre pour le moment.").'</p>';
		}

		// La mention précède la liste : elle annonce ce qu'on va lire, au lieu d'apprendre après coup
		// que ce n'en était qu'un extrait.
		$h = $this->getRemainder($cProducer->count(), $total, p("Votre site publie {value} producteur, cet aperçu en montre {shown}.", "Votre site publie les {value} producteurs, cet aperçu en montre {shown}.", $total, ['shown' => $cProducer->count()]));

		$h .= '<div class="website-widget-producers">';

			foreach($cProducer as $eProducer) {
				$h .= $this->getProducer($eProducer);
			}

		$h .= '</div>';

		return $h;

	}

	protected function getProducer(Producer $eProducer): string {

		$eStructure = $eProducer['producer'];

		$h = '<div class="website-widget-header-block website-widget-producer'.(($eProducer['photo'] !== NULL) ? ' website-widget-producer-with-photo' : '').'">';

			if($eProducer['photo'] !== NULL) {
				$h .= '<div class="website-widget-producer-photo" style="background-image: url('.new ProducerPhotoUi()->getUrlByElement($eProducer, 'l').')"></div>';
			}

			$h .= '<div class="website-widget-producer-head">';

				// Un site public ne montre que le logo que le producteur a déposé.
				if($eStructure['logo'] !== NULL) {
					$h .= '<div class="util-icon util-icon-round util-icon-sm util-icon-logo">'.\structure\StructureUi::getRealLogo($eStructure, 's').'</div>';
				}

				$organic = ($eStructure['organic'] === NULL) ? '' : \structure\StructureUi::getOrganicLogo($eStructure['organic'], '1.5rem');

				$h .= '<div>';
					$h .= '<h4>'.encode($eStructure['name']).'</h4>';
					if($eStructure['legalCity'] !== NULL or $organic !== '') {
						$h .= '<p class="website-widget-producer-place">';
							if($eStructure['legalCity'] !== NULL) {
								$h .= encode($eStructure['legalCity']);
							}
							if($organic !== '') {
								$h .= '<span class="website-widget-producer-organic">'.$organic.'</span>';
							}
						$h .= '</p>';
					}
				$h .= '</div>';

			$h .= '</div>';

			// Pas de repli sur la présentation de la structure : elle est écrite pour le profil public
			// de OTF, que 6 468 structures sur 6 473 tiennent fermé, et la reprendre ici publierait
			// par omission ce qui ne s'ouvre que par un geste (`base/structure/structure.yml`).
			if($eProducer['description'] !== NULL) {
				$h .= new \editor\EditorUi()->value($eProducer['description'], attributes: ['class' => 'website-widget-producer-description']);
			}

			if($eStructure['url'] !== NULL) {
				$h .= '<p><a href="'.encode($eStructure['url']).'" target="_blank">'.s("Son site internet").'</a></p>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * `$eDistributionNext` est la date que l'en-tête met en avant, choisie par
	 * `WidgetLib::getDistributions()` sur tout le calendrier : vide quand toutes les dates à
	 * venir sont annulées, une annulée ne titrant jamais l'en-tête. Le choix est fait avant la borne de
	 * l'aperçu, pour que l'aperçu et le site mettent en avant la même date.
	 */
	public function getDistributions(\Collection $cDistribution, Distribution $eDistributionNext, int $total = 0): string {

		\Asset::css('website', 'widget.css');

		if($cDistribution->empty()) {
			return '<p>'.s("Les prochaines distributions ne sont pas encore programmées.").'</p>';
		}

		$h = $this->getRemainder($cDistribution->count(), $total, p("Votre site publie {value} date, cet aperçu en montre {shown}.", "Votre site publie les {value} dates, cet aperçu en montre {shown}.", $total, ['shown' => $cDistribution->count()]));

		$h .= '<div class="website-widget-distributions">';

			if($eDistributionNext->empty()) {
				$h .= '<p>'.s("Les prochaines distributions sont toutes annulées.").'</p>';
			} else {
				$h .= $this->getNext($eDistributionNext);
			}

			// Le calendrier garde toutes les dates, y compris celle que l'en-tête met en avant. Il ne
			// s'efface que lorsqu'il n'aurait rien à ajouter à un en-tête qui porte déjà la seule date.
			if($cDistribution->count() > 1 or $eDistributionNext->empty()) {
				$h .= $this->getCalendar($cDistribution, $eDistributionNext->empty() ? NULL : DistributionUi::getSlotSharedValue($eDistributionNext));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un lien et non le formulaire : la page publique du formulaire vit sur le domaine de
	 * Ouvretaferme, et le site de l'AMAP n'en héberge que la porte, d'où l'adresse absolue.
	 *
	 * Aucune feuille à charger, contrairement aux deux autres rendus : `btn btn-primary` est déjà la
	 * classe que chaque thème de site redessine (`main .btn.btn-primary` dans les `design-*.css`), et
	 * c'est elle qui donne au bouton l'allure des formulaires de contact et de lettre d'information.
	 *
	 * Au-dessus du bouton, ce qu'engage l'adhésion, lu sur les réglages : une phrase dont le réglage
	 * est éteint se tait, et seul l'accord du bureau se dit toujours. `$endAt` est l'échéance d'une
	 * adhésion prise aujourd'hui, nulle quand la cotisation est éteinte. `$hasDuties` dit que les
	 * permanences sont allumées et qu'au moins un poste est posé.
	 */
	public function getMembership(\structure\Structure $eStructure, Configuration $eConfiguration, ?string $endAt, bool $hasDuties): string {

		// Fermée, l'AMAP ne prend plus de demande (`MembershipRequest::acceptCreate()`) : le bloc dit
		// pourquoi à la place du bouton, qui ne mènerait plus au formulaire.
		if($eStructure->active() === FALSE) {
			return $this->getMembershipClosed();
		}

		$sentences = [];

		if($eConfiguration->hasFeature('membership')) {

			$duration = match($eConfiguration['membershipRenewAt']) {
				Configuration::ANNIVERSARY => s("un an"),
				Configuration::FIXED_DATE => s("jusqu'au {value}", \util\DateUi::textual($endAt, \util\DateUi::DATE)),
			};

			if($eConfiguration->hasMembershipPrice() === FALSE) {
				$sentences[] = s("L'adhésion vaut {duration} et demande une cotisation.", ['duration' => $duration]);
			} else if($eConfiguration['membershipPriceTo'] === 0.0) {
				$sentences[] = s("L'adhésion vaut {duration} et elle est gratuite.", ['duration' => $duration]);
			} else if($eConfiguration['cMembershipPrice']->count() === 1) {
				$sentences[] = s("L'adhésion vaut {duration}, pour une cotisation de {amount}.", ['duration' => $duration, 'amount' => ConfigurationUi::getMembershipPricesByName($eConfiguration['cMembershipPrice'])]);
			} else {
				$sentences[] = s("L'adhésion vaut {duration}, et vous réglez {prices}.", ['duration' => $duration, 'prices' => ConfigurationUi::getMembershipPricesByName($eConfiguration['cMembershipPrice'])]);
			}

		}

		if($hasDuties) {
			$sentences[] = s("Chaque adhérent tient des permanences aux distributions.");
		}

		$sentences[] = s("Le bureau accepte chaque adhésion avant que vous souscriviez aux contrats de votre choix.");

		$h = '<p>'.implode(' ', $sentences).'</p>';
		$h .= '<p><a href="'.MembershipRequestUi::urlPublicAbsolute($eStructure).'" class="btn btn-primary">'.s("Demander à adhérer").'</a></p>';

		return $h;

	}

	protected function getMembershipClosed(): string {
		return '<p>'.s("L'AMAP est fermée et ne prend plus d'adhésion.").'</p>';
	}

	/**
	 * Ce que l'aperçu du back-office dit de ce qu'il ne montre pas.
	 *
	 * Le site publie tout, donc `$total` y vaut ce qui est rendu et la ligne ne sort pas. Elle ne
	 * paraît que pour une liste bornée, c'est-à-dire dans le panneau qui pose la borne. Le pluriel
	 * de la phrase pivote sur le total, qui est le nombre dont elle parle.
	 */
	protected function getRemainder(int $shown, int $total, string $label): string {

		if($total <= $shown) {
			return '';
		}

		return '<p class="util-helper website-widget-remainder">'.$label.'</p>';

	}

	protected function getNext(Distribution $eDistribution): string {

		$h = '<div class="website-widget-header-date">';

			$h .= '<div class="website-widget-header-block">';
				$h .= '<h4>📅&nbsp;&nbsp;'.s("Prochaine distribution").'</h4>';
				$h .= '<div class="website-widget-header-date-day">'.DistributionUi::getDistributionTitle($eDistribution).'</div>';

				$slot = $this->getSlot($eDistribution);

				if($slot !== '') {
					$h .= '<div class="website-widget-header-date-content">'.$slot.'</div>';
				}
			$h .= '</div>';

			// Sans point de retrait, pas de cadre : `DistributionUi::getPointLine()` répondrait ce qui
			// reste à faire au bureau, ce qu'une page publique n'a pas à porter.
			if($eDistribution['cPoint']->notEmpty()) {

				$h .= '<div class="website-widget-header-block website-widget-header-period">';
					$h .= '<h4>📍&nbsp;&nbsp;'.p("Point de retrait", "Points de retrait", $eDistribution['cPoint']->count()).'</h4>';
					foreach(DistributionUi::getPointsLines($eDistribution) as $line) {
						$h .= '<div>'.$line.'</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La saison, un mois par ligne de dates : une ligne par date mettait 51 jeudis l'un sous l'autre au
	 * téléphone. Les dates sont du texte et non des jetons, qu'un site ne cliquerait pas et qui
	 * ressembleraient à des boutons. Une date garde à côté d'elle ce qui la distingue, son créneau propre
	 * ou son annulation (`getDaySlot()`).
	 */
	protected function getCalendar(\Collection $cDistribution, ?string $slotHeader): string {

		$h = '<div class="website-widget-header-block website-widget-distributions-list">';

			$month = NULL;

			foreach($cDistribution as $eDistribution) {

				$deliveryDate = $eDistribution['shopDate']['deliveryDate'];
				$monthCurrent = \util\DateUi::textual($deliveryDate, \util\DateUi::MONTH_YEAR);

				if($monthCurrent !== $month) {

					if($month !== NULL) {
						$h .= '</div>';
					}

					$month = $monthCurrent;

					$h .= '<div class="util-label website-widget-distributions-month">'.encode(ucfirst($month)).'</div>';
					$h .= '<div class="website-widget-distributions-days">';

				}

				$time = strtotime($deliveryDate);
				$slot = $this->getDaySlot($eDistribution, $slotHeader);

				$h .= '<span class="website-widget-distributions-day">';
					$h .= \util\DateUi::getDayNameShort((int)date('N', $time)).' '.(int)date('j', $time);
					if($slot !== '') {
						$h .= ' '.$slot;
					}
				$h .= '</span>';

			}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que l'en-tête dit de l'heure : l'annulation prend la place du créneau, qui n'a plus de sens
	 * quand la distribution n'a pas lieu. Des points à des heures différentes disent chacun la leur
	 * dans le cadre des points, et l'en-tête se tait.
	 */
	protected function getSlot(Distribution $eDistribution): string {

		if($eDistribution['status'] === Distribution::CANCELED) {
			return DistributionUi::getCanceledBadge();
		}

		return DistributionUi::getSlotSharedValue($eDistribution) ?? '';

	}

	/**
	 * Ce que la ligne du calendrier dit de l'heure.
	 *
	 * Le principe : une ligne ne porte que ce qui la distingue des autres. Un créneau commun à toutes
	 * les dates ne distingue rien, et `getSlotsCommon()` en tient la liste ; qu'elle compte deux
	 * entrées aujourd'hui est un état du calendrier, pas la règle, et une troisième s'y ajouterait
	 * sans que celle-ci soit rouverte.
	 *
	 * La règle du maquetteur, masquer le créneau qui vaut celui du point, est contenue dans cette
	 * liste. Elle ne suffisait pas seule : une date sans créneau propre reprend celui du point, donc
	 * dès que la date mise en avant porte le sien, toutes les autres lignes réimpriment celui du lieu.
	 */
	protected function getDaySlot(Distribution $eDistribution, ?string $slotHeader): string {

		if($eDistribution['status'] === Distribution::CANCELED) {
			return DistributionUi::getCanceledBadge();
		}

		$slot = DistributionUi::getSlotValue($eDistribution);

		if($slot === NULL) {
			return '';
		}

		return in_array($slot, $this->getSlotsCommon($eDistribution, $slotHeader), TRUE) ? '' : $slot;

	}

	/**
	 * Les créneaux qui ne distinguent aucune date des autres : celui que l'en-tête affiche déjà, et
	 * celui des lieux, que reprend toute date sans créneau propre.
	 *
	 * Le créneau des lieux se demande à `DistributionUi` par une date sans créneau à elle, plutôt que
	 * de se reformer à partir des colonnes des points : la mise en forme d'un créneau appartient à
	 * `DistributionUi`, et la refaire ici laisserait les deux écritures diverger.
	 */
	protected function getSlotsCommon(Distribution $eDistribution, ?string $slotHeader): array {

		$slotPoint = DistributionUi::getSlotValue(new Distribution([
			'slotStart' => NULL,
			'slotEnd' => NULL,
			'cPoint' => $eDistribution['cPoint']
		]));

		return array_values(array_filter([$slotHeader, $slotPoint], fn(?string $slot) => $slot !== NULL));

	}

	public function getProducersPanel(\Closure $widget): \Panel {

		$h = '<p>'.s("Le site internet de votre AMAP peut afficher les producteurs qui la livrent, tels que vous les tenez dans votre espace. La liste suit vos changements sans que vous ayez à revenir sur la page.").'</p>';

		$h .= '<p>'.s("Pour réaliser l'intégration, il vous suffit d'ajouter le code ci-dessous sur n'importe quelle page de votre site").'</p>';

		$h .= '<code>@producers</code>';

		$h .= '<br/>';

		$h .= '<h3>'.s("Aperçu du rendu sur votre site internet").'</h3>';

		$h .= '<div>'.$widget().'</div>';

		return new \Panel(
			id: 'panel-website-producers',
			title: s("Intégrer la liste des producteurs"),
			body: $h
		);

	}

	public function getDistributionsPanel(\Closure $widget): \Panel {

		$h = '<p>'.s("Le site internet de votre AMAP peut afficher le calendrier des distributions à venir, avec le lieu et le créneau de la prochaine. Une distribution annulée reste au calendrier et porte sa marque.").'</p>';

		$h .= '<p>'.s("Pour réaliser l'intégration, il vous suffit d'ajouter le code ci-dessous sur n'importe quelle page de votre site").'</p>';

		$h .= '<code>@distributions</code>';

		$h .= '<br/>';

		$h .= '<h3>'.s("Aperçu du rendu sur votre site internet").'</h3>';

		$h .= '<div>'.$widget().'</div>';

		return new \Panel(
			id: 'panel-website-distributions',
			title: s("Intégrer le calendrier des distributions"),
			body: $h
		);

	}

	public function getMembershipPanel(\structure\Structure $eStructure, bool $membership, \Closure $widget): \Panel {

		if($membership) {

			$h = '<p>'.s("Le site internet de votre AMAP peut afficher un bouton qui mène au formulaire d'adhésion en ligne. Chaque demande envoyée arrive dans votre espace, où vous l'acceptez ou la refusez.").'</p>';

			$h .= '<p>'.s("Pour réaliser l'intégration, il vous suffit d'ajouter le code ci-dessous sur n'importe quelle page de votre site").'</p>';

			$h .= '<code>@membership</code>';

			$h .= '<br/>';

			$h .= '<h3>'.s("Aperçu du rendu sur votre site internet").'</h3>';

			$h .= '<div>'.$widget().'</div>';

		} else {

			$h = '<div class="util-block-info">';
				$h .= '<p>'.s("Le formulaire d'adhésion en ligne de votre AMAP est fermé. Ouvrez-le dans les paramètres de l'AMAP pour pouvoir afficher sur votre site un bouton qui y mène.").'</p>';
				$h .= '<a href="'.ConfigurationUi::urlFeatures($eStructure).'" class="btn btn-secondary">'.s("Ouvrir le formulaire d'adhésion").'</a>';
			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-website-membership',
			title: s("Intégrer le bouton d'adhésion"),
			body: $h
		);

	}

}
?>
