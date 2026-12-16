<?php
namespace quotation;

class SuggestionUi {

	public function __construct() {

		\Asset::css('quotation', 'quotation.css');
		\Asset::js('quotation', 'suggestion.js');

	}

	/**
	 * Le code postal, demandé juste après le consentement.
	 *
	 * Avant les référentiels parce qu'il conditionne la publication : sans zone,
	 * les prix de la structure n'alimentent aucun agrégat. Le texte dit ce qu'on
	 * en fait et ce qu'il en coûte de ne pas le donner — c'est plus convaincant
	 * qu'une formule rassurante, et c'est vrai.
	 */
	public function getIdentityForm(\structure\Structure $eStructure, array $properties): string {

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$h .= $form->openAjax('/quotation/suggestion:doUpdateIdentity');
				$h .= $form->hidden('id', $eStructure);

				$h .= '<h2>'.(in_array('legalPostcode', $properties, TRUE) ? s("Où produisez-vous ?") : s("Qui êtes-vous ?")).'</h2>';

				if(in_array('legalPostcode', $properties, TRUE)) {
					$h .= '<p>'.s("Nous en tirons votre département et votre région, pour vous comparer aux producteurs proches de vous plutôt qu'à une moyenne nationale. Sans lui, vos prix ne peuvent entrer dans aucun calcul. Le code postal lui-même n'apparaît nulle part dans les relevés de prix.").'</p>';
				}

				// Le SIRET n'est proposé qu'en France, et il est facultatif : le dire ici
				// évite qu'on le prenne pour un blocage de plus avant d'accéder aux prix.
				if(in_array('siret', $properties, TRUE)) {
					$h .= '<p>'.s("Le numéro SIRET est demandé pour accéder aux relevés de prix : il atteste que vous êtes une structure immatriculée, et non un curieux venu lire les prix des autres. Il n'apparaît nulle part dans les relevés.").'</p>';
				}

				$h .= $form->dynamicGroups($eStructure, $properties);

				$h .= $form->group(content: $form->submit(s("Continuer")));

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	public function getSectorsForm(\structure\Structure $eStructure, \Collection $cSector, array $followed, Sector $eSectorAdded = new Sector()): string {

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$h .= $form->openAjax('/quotation/suggestion:doUpdateSectors');
				$h .= $form->hidden('id', $eStructure);

				// Le titre nomme la filière apparue, et le groupe qui l'a ajoutée : c'est la
				// seule chose qui explique pourquoi la question revient. Pas de marque « nouveau »
				// en plus sur la ligne, elle en porterait alors deux avec celle du réseau.
				if($eSectorAdded->notEmpty()) {

					$h .= '<h2>'.s("{community} a ajouté la filière {sector}", [
						'community' => encode($eSectorAdded['community']['name']),
						'sector' => encode($eSectorAdded['name']),
					]).'</h2>';

				} else {
					$h .= '<h2>'.s("Que produisez-vous ?").'</h2>';
				}

				// Le champ est rendu ici et dans le panneau de paramétrage par le même
				// helper : la liste dépend des groupes de la ferme, et deux rendus qui
				// divergeraient poseraient deux questions différentes.
				$h .= $form->group(SectorUi::getFollowLabel(), SectorUi::getFollowField($form, $cSector, $followed));

				// « Enregistrer » et non « Commencer » : la ferme qu'on interroge de nouveau
				// contribue depuis des mois, elle ne commence rien.
				$h .= $form->group(content: $form->submit($eSectorAdded->notEmpty() ? s("Enregistrer") : s("Commencer")));

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre des relevés de prix, commun aux deux écrans.
	 *
	 * Il était écrit deux fois dans les vues, et les deux avaient déjà divergé :
	 * l'une portait la marque, l'autre le titre du gabarit. Les onglets rendant les
	 * deux pages solidaires, le titre doit l'être aussi.
	 *
	 * La roue de paramétrage n'apparaît qu'avec le consentement : sans lui, elle
	 * n'ouvrirait que des pages elles-mêmes fermées.
	 */
	public function getTitle(\structure\Structure $eStructure, string $tools = ''): string {

		return \main\DesignUi::getPageHeader(
			s("Relevés de prix"),
			logo: \Asset::image('main', 'favicon.svg', ['style' => 'width: 3rem']),
			tools: $tools,
			settings: ($eStructure['consentData'] === TRUE) ? $this->getActions($eStructure) : ''
		);

	}

	/**
	 * Le menu des relevés de prix, dans les actions de l'en-tête.
	 *
	 * Deux entrées qui ne se ressemblent pas — un réglage et une explication — mais
	 * qui partagent d'être hors du geste courant : on vient ici pour saisir des prix
	 * ou pour les lire, pas pour régler ou pour comprendre. Les laisser dehors les
	 * mettait en concurrence avec la saisie ; la méthode traînait en bas de page, où
	 * un lien seul sur une ligne vide se lit comme un oubli.
	 */
	public function getActions(\structure\Structure $eStructure): string {

		$items = '<a href="/quotation/suggestion:updateSettings?id='.$eStructure['id'].'" class="dropdown-item">'.s("Paramétrer les relevés de prix").'</a>';
		$items .= '<a href="'.QuotationUi::url($eStructure).'/methode" class="dropdown-item">'.s("Méthodologie des relevés de prix").'</a>';

		return \main\DesignUi::getGear($items);

	}

	/**
	 * L'état des prix de la structure, en tête de page.
	 *
	 * Remplace la frise des mois : sans fenêtre calendaire, la question n'est
	 * plus « ai-je saisi ce mois-ci ? » mais « mes prix sont-ils encore
	 * valables ? ».
	 */
	public function getStatus(\structure\Structure $eStructure, array $status, bool $first = FALSE, bool $automatic = FALSE): string {

		if($status === []) {
			return '';
		}

		// L'accroche n'apparaît plus ici : elle est réservée aux deux écrans qui posent
		// une question avant de servir les relevés de prix, le consentement au partage et le
		// choix des référentiels. Ceux-là ont besoin d'expliquer à quoi l'on s'engage ;
		// celui qui a déjà répondu vient saisir ses prix, et la lui resservir repousse
		// d'un écran ce qu'il est venu faire.
		//
		// L'offre d'automatisation reste, elle : c'est à l'arrivant qu'elle épargne le
		// plus de travail.
		if($first and $status['published'] === 0) {
			return $this->getAutomation($eStructure, $status, $automatic);
		}

		// Tant que la ferme n'a jamais validé le formulaire, l'état ne compte pas des
		// prix transmis mais des prix proposés : annoncer qu'ils « alimentent les
		// relevés de prix » serait faux, et laisserait croire qu'il n'y a plus rien à faire.
		if($eStructure->conf(\structure\Feature::class)['hasQuotation'] === FALSE) {
			return $this->getUnconfirmed($status).$this->getAutomation($eStructure, $status, $automatic);
		}

		// Le liseré suit l'état : à faire tant qu'un prix tombé ou proposé attend d'être
		// confirmé, puisque ce geste suffit à le remettre dans les relevés, réussi quand
		// tout tient. Un bandeau de la même couleur en toutes circonstances ne se regarde
		// plus au bout de trois visites.
		$accent = ($status['expired'] > 0 or $status['proposed'] > 0) ? 'todo' : 'success';

		$title = p(
			"{value} de vos prix alimente les relevés.",
			"{value} de vos prix alimentent les relevés.",
			$status['published']
		);

		$content = '';

		// Les alertes se collectent avant de s'écrire : à une, un paragraphe comme
		// partout ailleurs ; à plusieurs, une liste, sans quoi trois phrases
		// empilées se lisent comme un seul texte suivi.
		$alerts = [];

		if($status['expired'] > 0) {
			$alerts[] = p(
				"{value} est périmé et ne compte plus, confirmez-le pour qu'il reprenne sa place.",
				"{value} sont périmés et ne comptent plus, confirmez-les pour qu'ils reprennent leur place.",
				$status['expired']
			);
		}

		if($status['paused'] > 0) {
			$alerts[] = p(
				"{value} cotation est en pause et n'est pas transmise.",
				"{value} cotations sont en pause et ne sont pas transmises.",
				$status['paused']
			);
		}

		// `expiring` compte les prix qui tombent dans les quinze jours : tant que la
		// première échéance est plus loin, la phrase n'appelle aucun geste et n'est
		// qu'un rappel de plus sur un écran qui en porte déjà. Elle est équivalente à
		// tester la date, et elle est déjà calculée côté Lib.
		if($status['expired'] === 0 and $status['proposed'] === 0 and $status['expiring'] > 0 and $status['nextExpiry'] !== NULL) {
			// Combien expirent à cette date, et non « vos prix » : une saison qui se
			// ferme fait tomber deux prix le 31/08 quand les cent vingt autres tiennent
			// jusqu'à la mi-octobre, et la phrase générale contredisait alors le
			// « valable 9 semaines » lu sur chaque ligne.
			$alerts[] = p(
				"Tout est à jour. {value} de vos prix expire le {date}, vous devrez le confirmer d'ici là pour qu'il continue de compter.",
				"Tout est à jour. {value} de vos prix expirent le {date}, vous devrez les confirmer d'ici là pour qu'ils continuent de compter.",
				$status['nextExpiryCount'],
				['date' => \util\DateUi::numeric($status['nextExpiry'])]
			);
		}

		if(count($alerts) === 1) {

			$content .= '<p>'.$alerts[0].'</p>';

		} else if($alerts !== []) {

			$content .= '<ul>';

				foreach($alerts as $alert) {
					$content .= '<li>'.$alert.'</li>';
				}

			$content .= '</ul>';

		}

		$h = \main\DesignUi::getAccentCard($accent, NULL, $title, $content, 'quotation-status', '');

		$h .= $this->getAutomation($eStructure, $status, $automatic);

		return $h;

	}

	/**
	 * L'état d'une ferme qui n'a encore rien transmis.
	 *
	 * Elle voit pourtant des montants dans le formulaire : ils viennent de ses
	 * produits et de ses catalogues, et rien n'est parti tant qu'elle n'a pas validé.
	 * C'est le seul écran où le compte de prix affiché ne mesure pas une
	 * contribution, et le dire vaut mieux que de laisser croire que c'est fait.
	 */
	private function getUnconfirmed(array $status): string {

		// Le compte des propositions plutôt qu'une phrase générale : c'est le nombre
		// de lignes déjà remplies, donc ce que la validation coûte vraiment.
		if($status['proposed'] > 0) {
			$h = '<p>'.p(
				"{value} prix vous est proposé d'après vos produits et vos catalogues. Vérifiez-le puis validez le formulaire ci-dessous : il entrera dans le prochain relevé, et vous ouvrira les prix des autres.",
				"{value} prix vous sont proposés d'après vos produits et vos catalogues. Vérifiez-les puis validez le formulaire ci-dessous : ils entreront dans le prochain relevé, et vous ouvriront les prix des autres.",
				$status['proposed']
			).'</p>';
		} else {
			$h = '<p>'.s("Renseignez vos prix dans le formulaire ci-dessous puis validez-le : ils entreront dans le prochain relevé, et vous ouvriront les prix des autres producteurs et productrices.").'</p>';
		}

		return \main\DesignUi::getAccentCard('todo', NULL, s("Vos prix ne sont pas encore transmis"), $h, 'quotation-status', '');

	}

	/**
	 * L'accroche de la fonctionnalité.
	 *
	 * Servie tant que la structure n'alimente pas les relevés de prix, y compris sur
	 * l'écran de choix des référentiels : c'est la toute première page qu'un
	 * arrivant voit, et celle où il faut lui dire à quoi il s'engage.
	 */
	public function getStart(array $reference): string {

		return \main\DesignUi::getStartPoster(
			title: s("Situez vos prix par rapport aux autres producteurs avec les relevés de prix"),
			word: s("relevés de prix"),
			content: '<p>'.s("Vous comparez ici vos prix à ceux des autres producteurs qui utilisent {siteName}.").'</p>',
			slate: [
				'title' => s("Dernier relevé"),
				'subtitle' => \util\DateUi::textual($reference['date'], \util\DateUi::DATE),
				'rows' => [
					[s("Producteurs"), \util\TextUi::number($reference['respondents'])],
					[s("Produits cotés"), \util\TextUi::number($reference['quotations'])],
				],
			],
			tools: [
				['arrow-left-right', s("Échange entre producteurs"), s("Vous renseignez vos prix et vous voyez ceux des autres producteurs."), 'commercialisation'],
				['magic', s("Saisie automatique"), s("Connectez vos produits aux relevés de prix, ils se mettent à jour automatiquement."), 'commercialisation'],
			],
			toolsLayout: 'cards'
		);

	}

	private function getUnfilter(\structure\Structure $eStructure): string {

		$h = '<div class="util-card quotation-automation">';
			$h .= '<div class="quotation-automation-actions">';
				$h .= '<a href="'.QuotationUi::url($eStructure).'" class="btn btn-outline-primary">'.s("Voir toutes les cotations").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'offre d'automatisation, sous l'état.
	 *
	 * Elle ne se montre que s'il y a quelque chose à proposer : sur une structure
	 * dont toutes les cotations sont déjà suivies, elle félicite au lieu d'inviter,
	 * et sur une structure sans aucun produit rattaché elle dit par quoi commencer.
	 */
	private function getAutomation(\structure\Structure $eStructure, array $status, bool $automatic = FALSE): string {

		if($status['eligible'] === 0 and $status['blocked'] === 0 and $status['running'] === 0) {
			return $automatic ? $this->getUnfilter($eStructure) : '';
		}

		// Les bloquées ne comptent pas dans ce verdict : elles n'ont aucun produit
		// rattaché, donc elles ne pouvaient pas basculer, et les exiger à zéro rendait
		// ces félicitations inatteignables. Mesuré sur la structure 7 : une cotation
		// éligible face à 68 sans produit, donc rien du tout une fois la dernière
		// basculée, là où c'est précisément le moment de dire que c'est fait.
		$done = ($status['eligible'] === 0 and $status['running'] > 0);

		if($done) {

			$title = p("Votre cotation se tient toute seule", "Vos {value} cotations se tiennent toutes seules", $status['running']);
			$info = p("Elle suit chaque nuit le tarif de vos produits et de vos catalogues, et son prix reste valable sans que vous reveniez.", "Elles suivent chaque nuit le tarif de vos produits et de vos catalogues, et leur prix reste valable sans que vous reveniez.", $status['running']);

			// Le même complément que sur la carte qui invite : féliciter sans dire ce qui
			// reste ferait croire que tout est réglé alors que des cotations attendent
			// encore un produit.
			if($status['blocked'] > 0) {
				$info .= ' '.p("{value} autre attend qu'un produit lui soit rattaché.", "{value} autres attendent qu'un produit leur soit rattaché.", $status['blocked']);
			}

		} else if($status['eligible'] > 0) {

			$title = p("{value} de vos cotations peut se tenir toute seule", "{value} de vos cotations peuvent s'actualiser toutes seules", $status['eligible']);
			$info = s("Leur prix suivrait chaque nuit le tarif de vos produits et de vos catalogues, et vous n'auriez plus à revenir le confirmer tous les {months} mois.", ['months' => QuotationSetting::VALIDITY_MONTHS]);

			if($status['blocked'] > 0) {
				$info .= ' '.p("{value} autre attend qu'un produit lui soit rattaché.", "{value} autres attendent qu'un produit leur soit rattaché.", $status['blocked']);
			}

		} else {

			// Il ne reste que des cotations sans produit : la carte n'a rien à faire
			// basculer, elle explique. Une structure qui suit déjà plusieurs cotations
			// n'a plus besoin de l'explication, et la carte ne lui dit rien de ce qui
			// lui manque — quelles cotations, quels produits — ce que la ligne
			// « Rattacher un produit » dit déjà à sa place.
			if($status['running'] >= QuotationSetting::AUTOMATIC_LEARNED) {
				return '';
			}

			$title = s("Vos prix peuvent s'actualiser tout seuls !");
			$info = s("Rattachez à chaque cotation des relevés de prix l'un de vos propres produits pour que les relevés de prix actualisent automatiquement votre tarif, et qu'il reste valable sans que vous reveniez !");

		}

		$h = '<div class="util-deck quotation-automation">';

			$h .= \main\DesignUi::getDeckHead('magic', 'commercialisation', $title, $info, large: TRUE);

			// Les boutons n'apparaissent que s'il y a quelque chose à basculer : sur une
			// structure déjà toute automatique, l'un basculerait zéro cotation et
			// l'autre isolerait une liste vide.
			if($status['eligible'] > 0 or $automatic) {

				$h .= '<div class="util-deck-band util-deck-band-doors">';

					// « Voir » avant « Tout passer » : on regarde avant de basculer treize
					// cotations d'un coup, et l'ordre de lecture doit le permettre. Le même
					// bouton fait le chemin inverse une fois la vue filtrée — sans lui, il
					// faudrait deviner que le formulaire est tronqué et par quoi.
					$h .= '<a href="'.QuotationUi::url($eStructure).($automatic ? '' : '?automatic=1').'" class="btn btn-sm btn-commercialisation-light">';
						$h .= $automatic ? s("Voir toutes les cotations") : s("Voir");
					$h .= '</a>';

					// ⚠️ Pas un `<a href>` avec data-ajax-method="post" : cet attribut n'est
					// lu que par les liens `data-ajax-submit` (form.js), un lien ordinaire
					// part donc en GET et `ModulePage::write()` lit `POST('id')`. Mesuré : le
					// bouton ne basculait rien, sans la moindre erreur à l'écran.
					if($status['eligible'] > 0) {
						$h .= '<button type="button" class="btn btn-sm btn-commercialisation-light" onclick="QuotationSuggestion.trackAll(this, '.$eStructure['id'].')">'.s("Tout passer en automatique").'</button>';
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * À qui vont les prix : les relevés de prix généraux, et les groupes de la structure.
	 *
	 * Le réglage vit ici et non dans un panneau de paramétrage parce que c'est au
	 * moment de saisir un prix qu'on se demande à qui il part. Sa conséquence est
	 * dite dans les deux sens : couper ferme aussi les relevés de prix du groupe, qui sont
	 * un échange comme les généraux.
	 *
	 * Le bouton « Confirmer mes prix » d'une collecte qui attend la ferme mène au bouton du bas de
	 * la page, que seule une ferme qui a des cotations porte (`$confirmable`) : sans elles, la page
	 * ne propose aucun geste, et la carte garde la phrase sans bouton.
	 */
	public function getContribution(\structure\Structure $eStructure, \Collection $cCommunity, bool $confirmable): string {

		if($cCommunity->empty()) {
			return '';
		}

		$form = new \util\FormUi();
		$h = '';

		foreach($cCommunity as $eCommunity) {

			$contributes = ($eCommunity['contributes'] ?? FALSE);

			$h .= '<div class="util-card quotation-contribution">';

				$h .= $form->openAjax('/quotation/suggestion:doUpdateContribution');
					$h .= $form->hidden('id', $eStructure);
					$h .= $form->hidden('community', $eCommunity);
					$h .= $form->hidden('contributes', $contributes ? '0' : '1');

					$h .= '<div class="quotation-contribution-body">';

						$h .= '<div class="util-card-title">'.s("Transmettre mes prix à {name}", ['name' => encode($eCommunity['name'])]).'</div>';

						$h .= '<div class="util-card-info">'.($contributes ?
							s("Vos prix comptent dans les relevés de prix de votre groupe, en plus des généraux.") :
							s("Vos prix ne comptent que dans les relevés de prix généraux. Sans votre contribution, ceux du groupe vous restent fermés.")
						).'</div>';

						if($eCommunity['eCollectAwaited']->notEmpty()) {
							$h .= '<div class="util-card-info"><b>'.s("{name} attend votre confirmation jusqu'au {date}.", [
								'name' => encode($eCommunity['name']),
								'date' => \util\DateUi::numeric($eCommunity['eCollectAwaited']['endsAt'], \util\DateUi::DAY_MONTH),
							]).'</b></div>';
						}

					$h .= '</div>';

					$h .= '<div class="quotation-contribution-action">';

						if($confirmable and $eCommunity['eCollectAwaited']->notEmpty()) {
							$h .= '<a href="'.QuotationUi::url($eStructure).'#quotation-confirm" class="btn btn-primary">'.s("Confirmer mes prix").'</a>';
						}

						$h .= $form->submit($contributes ? s("Arrêter") : s("Transmettre"), ['class' => 'btn btn-outline-primary']);

					$h .= '</div>';

				$h .= $form->close();

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les deux faces des relevés de prix : ce qu'on donne, ce qu'on lit.
	 *
	 * Deux pages et non deux volets d'un même écran — chacune a sa route, et c'est
	 * ce qui permet d'en garder une en mémoire ou de la partager. Les onglets ne
	 * font donc que des liens, sans `Lime.Tab`.
	 */
	public function getTabs(\structure\Structure $eStructure, string $current, bool $regions = FALSE): string {

		$url = QuotationUi::url($eStructure);

		$tabs = '<a href="'.$url.'/resultats" class="tab-item'.(($current === 'results') ? ' selected' : '').'">'.s("Les prix du moment").'</a>';
		$tabs .= '<a href="'.$url.'" class="tab-item'.(($current === 'prices') ? ' selected' : '').'">'.s("Renseigner mes prix").'</a>';

		if($regions) {
			$tabs .= '<a href="'.$url.'/regions" class="tab-item'.(($current === 'regions') ? ' selected' : '').'">'.s("Comparer les régions").'</a>';
		}

		return \main\DesignUi::getPageTabs($tabs, fold: TRUE);

	}

	/**
	 * Le formulaire de saisie : une ligne par cotation, deux prix par ligne.
	 *
	 * Le champ est nommé price[<cotation>_<canal>] — indexé par la propriété, ce
	 * que buildIndex() attend pour valider chaque prix contre le schéma.
	 */
	public function getForm(\structure\Structure $eStructure, \Collection $cQuotation, Configuration $eConfiguration, bool $automatic = FALSE): string {

		$urlAll = QuotationUi::url($eStructure);

		if($cQuotation->empty()) {

			// Filtrée et vide, la liste ne dit pas la même chose que vide tout court :
			// les relevés de prix de la structure ne sont pas en cause, c'est la vue. Sans la
			// distinction, on lit « aucun produit » et on croit avoir tout perdu.
			if($automatic) {

				$h = '<div class="util-empty quotation-automation-empty">';
					$h .= '<div>'.s("Aucune cotation ne peut passer en automatique.").'</div>';
					// Le retour en bouton et non en lien dans la phrase : c'est la seule
					// chose à faire depuis cet écran, et un lien noyé dans une ligne de
					// texte gris ne se lit pas comme une sortie.
					$h .= '<a href="'.$urlAll.'" class="btn btn-outline-primary">'.s("Voir toutes les cotations").'</a>';
				$h .= '</div>';

				return $h;

			}

			return '<div class="util-empty">'.s("Aucun produit dans vos relevés de prix.").'</div>';

		}

		$form = new \util\FormUi();

		// Une ferme non assujettie vend au même prix des deux côtés : lui afficher
		// « TTC » et « HT » lui fait chercher une différence qui n'existe pas chez
		// elle. Le drapeau est lu une fois et descend jusqu'aux cellules — il ne
		// change pas d'une ligne à l'autre.
		$vat = (bool)$eStructure->conf()['hasVat'];

		// Le titre dit ce que la liste contient, pas seulement ce qu'on y fait : une
		// liste tronquée sous un titre inchangé se lit comme la liste entière, et on
		// conclut que ses propres cotations ont disparu.
		// Le titre entre dans le conteneur : la confirmation remplace le bloc entier, et
		// « Transmettre mes prix » laissé seul au-dessus du message contredirait ce
		// qu'il annonce.
		$h = '<div id="quotation-entry">';

		$h .= '<h2>'.($automatic ? s("Les cotations qui peuvent passer en suivi automatique") : s("Transmettre mes prix")).'</h2>';
		$h .= $form->openAjax('/quotation/suggestion:doUpdatePrices');
			$h .= $form->hidden('id', $eStructure);

			// Un tableau par référentiel : les légumes et les plants ne se comparent
			// pas et ne se remplissent pas dans le même mouvement. La collection est
			// déjà triée par secteur, il suffit de couper au changement.
			$sector = NULL;

			foreach($cQuotation as $eQuotation) {

				if($eQuotation['sector']['id'] !== $sector) {

					if($sector !== NULL) {
						$h .= $this->closeTable();
					}

					$sector = $eQuotation['sector']['id'];
					$h .= '<div class="quotation-sector">';
					// `h2` comme sur les trois autres écrans : la hiérarchie était cohérente
					// dans la page et pas entre les pages, un titre de filière sortant à
					// 22 px ici et 32 px ailleurs.
					$h .= '<div class="quotation-sector-head"><h2>'.SectorUi::getLabel($eQuotation['sector']).'</h2></div>';
					$h .= $this->openTable($vat);

				}

				$h .= $this->getRow($form, $eStructure, $eQuotation, $vat);

			}

			$h .= $this->closeTable();

			if($eStructure->conf(\structure\Feature::class)['hasQuotation'] == FALSE) {

				$eConfiguration['quotationAlert'] = Configuration::MONTHLY;

				$h .= $form->dynamicGroup(
					$eConfiguration,
					'quotationAlert'
				);

			}

			// Confirmer sans rien changer est un geste plein : il repousse l'échéance de
			// toute la validité. Le bouton ne peut donc pas parler d'enregistrer des
			// modifications, et la phrase qui l'accompagne est là pour que personne ne
			// s'abstienne faute d'avoir quelque chose à corriger.
			$h .= '<br/>';
			$h .= $form->submit(s("Confirmer mes prix"), ['id' => 'quotation-confirm', 'class' => 'btn btn-primary btn-xl']);

		$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui remplace le formulaire une fois les prix confirmés.
	 *
	 * Le formulaire s'efface au lieu de rester sous un bandeau : deux cent cinquante
	 * champs qu'on vient de valider n'appellent plus aucun geste, et les laisser
	 * affichés fait douter que l'envoi ait eu lieu. Rien n'est mémorisé — c'est
	 * l'état d'une réponse, pas celui de la structure, et la visite suivante rouvre
	 * le formulaire comme si de rien n'était.
	 */
	public function getConfirmed(\structure\Structure $eStructure): string {

		$url = QuotationUi::url($eStructure);

		$h = '<div class="util-block-success">';

			$h .= '<h3>'.s("Merci, c'est transmis !").'</h3>';

			$h .= '<p>'.s("Vos prix alimentent les relevés de prix jusqu'au {date}. Repassez avant cette date pour les confirmer, et ils continueront de compter.", [
				'date' => \util\DateUi::numeric(SuggestionLib::getValidUntil()),
			]).'</p>';

			// Boutons blancs et non `btn-primary` : sur le fond vert du bloc, un contour
			// vert ne se lit pas. `util-buttons` est écarté pour la même raison de
			// justesse — c'est une grille de trois cartes, pas deux boutons côte à côte.
			$h .= '<div class="mt-1">';

				$h .= '<a href="'.$url.'/resultats" class="btn btn-white">'.s("Voir les prix du moment").'</a> ';

				$h .= '<a href="'.$url.'" class="btn btn-outline-white">'.s("Revoir mes prix").'</a>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'ouverture d'une filière : la grille et son en-tête.
	 *
	 * Une grille et non un tableau. Les deux disent la même chose ici — des
	 * colonnes qui s'alignent d'une ligne à l'autre — mais un tableau n'a qu'une
	 * réponse au rétrécissement : déborder. La grille en a une par palier, parce
	 * que le gabarit vit dans la feuille de style et non dans le balisage.
	 *
	 * Chaque ligne est elle-même une grille en `subgrid` : elle reprend les pistes
	 * du conteneur au lieu de les recalculer, ce qui donne l'alignement du tableau
	 * tout en gardant la ligne comme un seul élément — c'est lui qui porte le
	 * survol, l'alternance et, en dessous de 992px, le repli de ses cellules sur
	 * une seconde ligne.
	 */
	private function openTable(bool $vat): string {

		$h = '<div class="util-table util-table-bordered util-table-sticky util-table-plain quotation-entry-grid">';

			$h .= '<div class="util-table-head quotation-entry-header">';

				$h .= '<div>'.s("Cotation").'</div>';
				// L'assiette sous l'intitulé plutôt qu'à côté : la colonne est étroite, et
				// c'est la mention que l'œil cherche en descendant dans la grille.
				$h .= '<div>'.s("Vente directe").($vat ? '<small>'.s("TTC").'</small>' : '').'</div>';
				$h .= '<div>'.s("Vente en magasin").($vat ? '<small>'.s("HT").'</small>' : '').'</div>';

				// Déléguer la tenue d'un prix demande de savoir ce qu'on délègue :
				// l'explication vaut pour toute la colonne, elle se donne une fois en
				// tête plutôt que sur chacune des vingt lignes. En menu déroulant et
				// non en `title` : deux phrases dans une infobulle de navigateur se
				// lisent mal et s'effacent au premier mouvement de souris.
				$h .= '<div>';
					$h .= s("Suivi automatique du prix").' ';
					$h .= '<a data-dropdown="bottom-start" class="quotation-info">'.\Asset::icon('info-circle').'</a>';
					$h .= '<div class="dropdown-list quotation-info-list">';
						$h .= '<div class="dropdown-text"><b>'.s("Le suivi automatique").'</b> — '.s("chaque nuit, nous calculons la moyenne du tarif de vos produits rattachés et de leurs prix en catalogue, ramenée à l'unité de la cotation.").'</div>';
						$h .= '<div class="dropdown-text">'.s("Si elle s'écarte de plus de {value} de votre prix actuel, celui-ci est mis à jour et sa validité repart pour {months} mois. Vous gardez la main : corriger un prix à la volée désactive le suivi sur cette cotation.", [
							'value' => \util\TextUi::money(QuotationSetting::AUTOMATIC_THRESHOLD, precision: 2),
							'months' => QuotationSetting::VALIDITY_MONTHS,
						]).'</div>';
					$h .= '</div>';
				$h .= '</div>';

			$h .= '</div>';

		return $h;

	}

	private function closeTable(): string {
		return '</div></div>';
	}

	/**
	 * Une ligne seule, pour la remplacer en place après un geste qui ne concerne
	 * qu'elle : basculer le suivi, rattacher un produit, répondre à une suggestion.
	 * Recharger toute la page effaçait les prix tapés dans les autres lignes et pas
	 * encore confirmés.
	 */
	public function getRowRefreshed(\structure\Structure $eStructure, Quotation $eQuotation): string {

		return $this->getRow(new \util\FormUi(), $eStructure, $eQuotation, (bool)$eStructure->conf()['hasVat']);

	}

	private function getRow(\util\FormUi $form, \structure\Structure $eStructure, Quotation $eQuotation, bool $vat): string {

		$paused = ($eQuotation['paused'] ?? FALSE);

		$h = '<div id="quotation-entry-row-'.$eQuotation['id'].'" class="util-table-row quotation-entry-row'.($paused ? ' is-paused' : '').'">';

			$name = '<span>';
				$name .= '<span>'.encode($eQuotation['name']).'</span> ';
				$name .= '<span class="quotation-entry-unit">'.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]).'</span>';
			$name .= '</span>';

			$h .= '<div class="quotation-entry-name">';
				$h .= TableUi::getVignette($eQuotation, $name);
			$h .= '</div>';

			if($paused) {

				$h .= $this->getPause($eStructure, $eQuotation);

			} else {

				$h .= $this->getPriceCell($form, $eQuotation, Suggestion::PRIVATE, $vat);
				$h .= $this->getPriceCell($form, $eQuotation, Suggestion::PRO, $vat);
				$h .= $this->getSourceCell($form, $eStructure, $eQuotation);

			}

		$h .= '</div>';

		return $h;

	}

	private function getPauseItem(\structure\Structure $eStructure, Quotation $eQuotation): string {

		if($eQuotation['paused'] ?? FALSE) {
			return '';
		}

		$call = 'QuotationSuggestion.updatePause(this, '.$eStructure['id'].', '.$eQuotation['id'].', true)';

		return '<a class="dropdown-item" onclick="'.$call.'">'.s("Ne plus transmettre cette cotation").'</a>';

	}

	private function getPause(\structure\Structure $eStructure, Quotation $eQuotation): string {

		$h = '<div class="quotation-pause">';

			$h .= '<span>'.s("Ce prix n'est plus transmis depuis le {value}", ['value' => \util\DateUi::numeric($eQuotation['pausedSince'])]).'</span>';

			$call = 'QuotationSuggestion.updatePause(this, '.$eStructure['id'].', '.$eQuotation['id'].', false)';

			$h .= '<button type="button" class="btn btn-sm btn-outline-primary" onclick="'.$call.'">'.s("Reprendre").'</button>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le suivi et sa matière, dans une seule cellule.
	 *
	 * Les deux colonnes disaient une seule chose : d'où vient ce prix et est-ce
	 * qu'il se tient tout seul. Le suivi n'est pas une propriété de la cotation
	 * mais de ses produits rattachés — sans eux il n'existe pas. Séparés, il
	 * fallait lire deux cellules pour reconstituer une phrase, et la colonne de
	 * suivi restait grise et inerte sur les lignes sans produit.
	 */
	private function getSourceCell(\util\FormUi $form, \structure\Structure $eStructure, Quotation $eQuotation): string {

		// Une seule cellule de grille, deux blocs dedans : l'interrupteur à gauche, le
		// rattachement à droite. Toutes les lignes reçoivent la même piste, donc les
		// boutons s'alignent d'une ligne à l'autre sans qu'aucune largeur soit fixée —
		// c'est ce que les deux cellules d'avant servaient à obtenir.
		$h = '<div class="quotation-source">';

			$h .= '<div class="quotation-source-head">';
				$h .= $this->getTracking($form, $eStructure, $eQuotation);
				$h .= $this->getProducts($eStructure, $eQuotation);
			$h .= '</div>';

			// Les propositions sous les deux, sur toute la largeur de la cellule : elles
			// portent un nom de produit et deux boutons, et rangées dans la colonne de
			// droite elles s'y écrasaient contre le bord.
			$h .= $this->getSuggestions($eStructure, $eQuotation, $eQuotation['cQuotationProductSuggested'] ?? new \Collection());

		$h .= '</div>';

		return $h;

	}

	private static function getAttachLabel(): string {

		return s("Rattachez un produit pour activer le suivi automatique des prix");

	}

	/**
	 * L'interrupteur, à gauche de la liste des produits.
	 *
	 * Son libellé prend trois formes : éteint il dit le geste, allumé il dit
	 * l'état — une fois le suivi en place, « activer » n'a plus rien à proposer —,
	 * et sans produit il dit par quoi commencer plutôt que de proposer une bascule
	 * impossible.
	 */
	private function getTracking(\util\FormUi $form, \structure\Structure $eStructure, Quotation $eQuotation): string {

		$trackable = ($eQuotation['trackable'] ?? FALSE);
		$tracked = ($eQuotation['tracked'] ?? FALSE);

		$h = '<div class="quotation-source-tracking">';

			// Sans produit rattaché, pas d'interrupteur du tout : un bouton éteint et
			// grisé se lit comme une panne, alors qu'il ne manque qu'un rattachement.
			// La phrase dit quoi faire, elle suffit.
			if($trackable) {

				// À l'allumage, un panneau dit d'où viendra le prix : quels produits,
				// comment ils se combinent, et ce que ça donne aujourd'hui. Un producteur
				// découvrait sinon une moyenne entre deux produits qu'il ne compare pas —
				// sa courgette et son gros calibre — sans rien pour la rattacher à ce
				// qu'il vend. Le panneau se coupe depuis lui-même (quotationConfirmTracking),
				// une fois la règle comprise ; le JS ne l'ouvre que si le réglage le dit.
				$confirm = ($tracked === FALSE and $eStructure->conf(Configuration::class)['quotationConfirmTracking']);

				$switch = $form->switch(
					'tracked['.$eQuotation['id'].']',
					$tracked,
					[
						'class' => 'field-switch-sm',
						'onchange' => 'QuotationSuggestion.updateTracking(input, '.$eStructure['id'].', '.$eQuotation['id'].', '.($confirm ? 'true' : 'false').')',
					]
				);

				$h .= '<div class="quotation-source-tracking-head">';

					// La confirmation d'extinction reste native : activer ne fait rien
					// perdre, éteindre si. Elle est posée sur une enveloppe et non sur
					// l'interrupteur — `$form->switch()` n'émet que ses propres attributs.
					// Elle fonctionne malgré le `onclick` en ligne de l'interrupteur parce
					// que `delegateEventListener` écoute en **capture** : le handler de
					// `data-confirm` s'exécute avant que l'événement n'atteigne sa cible.
					if($tracked) {
						$h .= '<span data-confirm="'.encode(s("Le prix de cette cotation ne se mettra plus à jour tout seul, et vous devrez le confirmer tous les {months} mois. Continuer ?", ['months' => QuotationSetting::VALIDITY_MONTHS])).'">'.$switch.'</span>';
					} else {
						$h .= $switch;
					}

				$h .= '</div>';

			}

			if($trackable === FALSE) {
				$label = self::getAttachLabel();
			} else if($tracked) {
				$label = s("Suivi automatique activé");
			} else {
				$label = s("Activer le suivi automatique");
			}

			$h .= '<div class="quotation-source-tracking-label">'.\Asset::icon('magic').' '.$label.'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que le suivi automatique va faire, avant qu'on l'allume.
	 *
	 * Un panneau et non un `confirm()` natif : le texte liste des produits et des
	 * prix, et la boîte du navigateur le tronquait derrière un ascenseur, sans
	 * mise en forme. Le détail par produit vient de SuggestionLib::addProposals(),
	 * qui le calcule de toute façon pour le total. Le formulaire poste vers
	 * doUpdateTracking, exactement comme l'interrupteur : le panneau ne fait
	 * qu'expliquer avant le même geste.
	 */
	public function confirmTracking(\structure\Structure $eStructure, Quotation $eQuotation): \Panel {

		$form = new \util\FormUi();

		$vat = (bool)$eStructure->conf()['hasVat'];
		$unit = encode($eQuotation['unit']['short'] ?? $eQuotation['unit']['singular'] ?? '');
		$details = $eQuotation['proposalDetail'] ?? [];

		$body = $form->openAjax('/quotation/suggestion:doUpdateTracking');

			$body .= $form->hidden('id', $eStructure);
			$body .= $form->hidden('quotation', $eQuotation);
			$body .= $form->hidden('tracked', 1);

			$text = s("Chaque nuit, les relevés de prix recalculeront le prix de cette cotation à partir du tarif de vos produits et de leurs prix en catalogue, et il restera valable sans que vous reveniez.");
			$text .= '<br/>';

			// La règle est dite en clair parce que c'est elle qui surprend : deux
			// produits de gamme différente pèsent autant l'un que l'autre.
			if(count($details) > 1) {
				$text .= s("Pour chaque produit, les relevés de prix font la moyenne de son tarif et de ses prix en catalogue, ramenée à l'unité de la cotation. Le prix retenu est ensuite la moyenne entre les produits, à parts égales.");
			} else {
				$text .= s("Les relevés de prix font la moyenne du tarif du produit et de ses prix en catalogue, ramenée à l'unité de la cotation.");
			}

			$body .= \main\DesignUi::getCallout('info', '<p>'.$text.'</p>');

			// Un tableau et non une liste : les deux canaux se lisent en colonnes, et
			// le prix retenu se pose en pied, sous les produits qui le composent — la
			// moyenne se voit avant de se lire.
			$body .= '<table class="tr-bordered quotation-tracking-table">';

				$body .= '<thead><tr>';
					$body .= '<th>'.($details === [] ? '' : s("Produit")).'</th>';
					$body .= '<th class="text-end">'.s("Vente directe").($vat ? ' <small>'.s("TTC").'</small>' : '').'</th>';
					$body .= '<th class="text-end">'.s("Vente en magasin").($vat ? ' <small>'.s("HT").'</small>' : '').'</th>';
				$body .= '</tr></thead>';

				$body .= '<tbody>';

					foreach($details as $detail) {

						$body .= '<tr>';
							$body .= '<td>'.encode($detail['name']).'</td>';
							$body .= '<td class="text-end">'.$this->getTrackingPrice($detail[Suggestion::PRIVATE] ?? NULL, $unit).'</td>';
							$body .= '<td class="text-end">'.$this->getTrackingPrice($detail[Suggestion::PRO] ?? NULL, $unit).'</td>';
						$body .= '</tr>';

					}

					$body .= '<tr class="tr-bold quotation-tracking-total">';
						$body .= '<td>'.s("Prix retenu aujourd'hui").'</td>';
						$body .= '<td class="text-end">'.$this->getTrackingPrice($eQuotation['proposalPrivate'], $unit).'</td>';
						$body .= '<td class="text-end">'.$this->getTrackingPrice($eQuotation['proposalPro'], $unit).'</td>';
					$body .= '</tr>';

				$body .= '</tbody>';

			$body .= '</table>';

			$body .= '<div class="quotation-tracking-actions">';
				$body .= $form->submit(s("Activer le suivi automatique")).' ';
				$body .= $form->checkbox('quotationConfirmTrackingStop', '1', [
					'callbackLabel' => fn($input) => $input.'  '.s("J'ai compris, ne plus afficher cette explication"),
				]);
			$body .= '</div>';

		$body .= $form->close();

		return new \Panel(
			id: 'panel-quotation-tracking',
			title: s("Suivi automatique du prix"),
			subTitle: encode($eQuotation['name']),
			body: $body
		);

	}

	private function getTrackingPrice(?float $price, string $unit): string {

		if($price === NULL) {
			return \util\TextUi::none();
		}

		return '<b>'.\util\TextUi::money($price).'</b> <small class="color-muted">/ '.$unit.'</small>';

	}

	/**
	 * Les produits qui alimentent le prix, repliés dans un menu.
	 *
	 * Nommés un par un et non comptés : « d'après 3 produits » ne dit pas
	 * *lesquels*, et c'est la question qu'on se pose quand un prix proposé ne
	 * ressemble à rien. Mais dépliés sur chaque ligne, ils faisaient une colonne
	 * plus haute que tout le reste — le menu garde les noms à un clic sans les
	 * imposer à qui ne les cherche pas.
	 *
	 * Les propositions de rattachement, elles, ne sont pas ici : elles sont rendues
	 * sous la cellule entière par getSourceCell(), sur toute sa largeur.
	 */
	private function getProducts(\structure\Structure $eStructure, Quotation $eQuotation): string {

		$cQuotationProduct = $eQuotation['cQuotationProduct'] ?? new \Collection();

		$url = '/quotation/suggestion:updateProducts?id='.$eStructure['id'].'&quotation='.$eQuotation['id'];

		$h = '<div class="quotation-source-products">';

			// Rien de rattaché : le bouton direct plutôt qu'un menu déroulant qui
			// n'aurait qu'une entrée. Les propositions éventuelles ne sont plus ici,
			// elles sont posées sous la cellule entière.
			if($cQuotationProduct->empty()) {

				$item = $this->getPauseItem($eStructure, $eQuotation);

				// Un seul bouton qui déroule, et non un bouton flanqué d'un « ⋯ » : c'est
				// ce que le produit fait quand une action principale en cache d'autres
				// (`shop/ui/ShopManage.u.php:339`). Sans second geste, il reste un lien
				// simple, comme au même endroit.
				if($item === '') {

					$h .= '<a href="'.$url.'" class="btn btn-outline-primary">'.s("Rattacher un produit").'</a>';
					$h .= '</div>';

					return $h;

				}

				$h .= '<a data-dropdown="bottom-end" class="btn btn-outline-primary dropdown-toggle">'.s("Rattacher un produit").'</a>';

				$h .= '<div class="dropdown-list">';
					$h .= '<a href="'.$url.'" class="dropdown-item">'.s("Rattacher un produit").'</a>';
					$h .= '<div class="dropdown-divider"></div>';
					$h .= $item;
				$h .= '</div>';

				$h .= '</div>';

				return $h;

			}

			$label = p("{value} produit", "{value} produits", $cQuotationProduct->count());

			// `bottom-end` et non `bottom-start` : le bouton vit dans la dernière colonne,
			// et le repli automatique de Lime.Stick.move() compare à window.innerWidth,
			// barre de défilement comprise — il laisse donc passer une quinzaine de
			// pixels de débordement sur un contrôle collé au bord droit.
			$h .= '<a data-dropdown="bottom-end" class="btn btn-outline-primary dropdown-toggle">';

				// Les vignettes avant le compte : sur une ligne de tableau, la couleur
				// d'un produit se reconnaît plus vite que son nom, et elle dit déjà d'où
				// vient le prix sans qu'on ait à ouvrir le menu. Elles se chevauchent aux
				// deux tiers, ce qui en loge six dans moins de trois — au delà, le
				// compte, qui est l'information exacte, serait rejeté hors du regard.
				$vignettes = 0;

				foreach($cQuotationProduct as $eQuotationProduct) {

					if($vignettes >= 6) {
						break;
					}

					$h .= \product\ProductUi::getVignette($eQuotationProduct['product'], '1.75rem');
					$vignettes++;

				}

				$h .= $label;
			$h .= '</a>';

			$h .= '<div class="dropdown-list">';

				foreach($cQuotationProduct as $eQuotationProduct) {

					$eProduct = $eQuotationProduct['product'];

					$h .= '<div class="dropdown-item quotation-source-line">';

						$h .= '<a href="'.\product\ProductUi::url($eProduct).'" class="quotation-source-item">';
							$h .= \product\ProductUi::getVignette($eProduct, '1.125rem');
							$h .= '<span>'.$this->getProductName($eProduct).'</span>';
							// L'unité du produit, pas celle de la cotation : c'est la seule chose
							// qui distingue deux lignes du même nom — « Tomate cerise » au kilo et
							// « Tomate cerise » en barquette — et c'est elle qui explique un prix
							// qui paraît hors sol une fois converti.
							$h .= $this->getProductUnit($eProduct);
						$h .= '</a>';

						$h .= $this->getDetachButton($eStructure, $eQuotation, $eProduct);

					$h .= '</div>';

				}

				if($cQuotationProduct->notEmpty()) {
					$h .= '<div class="dropdown-divider"></div>';
				}

				$h .= '<a href="'.$url.'" class="dropdown-item">'.s("Rattacher un autre produit").'</a>';

				$item = $this->getPauseItem($eStructure, $eQuotation);

				if($item !== '') {
					$h .= '<div class="dropdown-divider"></div>'.$item;
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les rattachements proposés, à même la ligne et non dans le menu.
	 *
	 * Une réponse attendue qui n'existe que derrière un menu fermé n'est jamais
	 * donnée : le compte porté par le bouton disait qu'il y avait quelque chose à
	 * faire sans dire quoi, et il fallait ouvrir pour l'apprendre. Dépliées, les
	 * propositions se répondent d'un clic depuis la ligne.
	 */
	private function getSuggestions(\structure\Structure $eStructure, Quotation $eQuotation, \Collection $cQuotationProductSuggested): string {

		if($cQuotationProductSuggested->empty()) {
			return '';
		}

		$h = '<div class="quotation-source-suggestions">';

			// Un titre, sinon deux boutons apparaissent sous la ligne sans qu'on sache
			// à quoi ils répondent : le nom du produit ne dit pas que c'est une
			// proposition, il ressemble à un rattachement déjà fait.
			$h .= '<h6 class="mb-0">'.p("Suggestion de produit", "Suggestions de produit", $cQuotationProductSuggested->count()).'</h6>';

			foreach($cQuotationProductSuggested as $eQuotationProduct) {

				$eProduct = $eQuotationProduct['product'];

				$h .= '<div class="quotation-source-suggestion">';

					$h .= '<span class="quotation-source-item">';
						$h .= \product\ProductUi::getVignette($eProduct, '1.125rem');
						$h .= '<span>'.$this->getProductName($eProduct).'</span>';
						$h .= $this->getProductUnit($eProduct);
					$h .= '</span>';

					$h .= '<span class="quotation-source-answer">';
						$h .= $this->getSuggestionButton($eStructure, $eQuotation, $eProduct, Product::ACCEPTED, s("Ajouter"));
						$h .= $this->getSuggestionButton($eStructure, $eQuotation, $eProduct, Product::REFUSED, \Asset::icon('x-lg'));
					$h .= '</span>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bouton d'une réponse à une suggestion.
	 *
	 * ⚠️ Surtout pas un `<form>` : la cellule est déjà à l'intérieur du formulaire
	 * des prix, et un formulaire imbriqué est ignoré par le navigateur, si bien que le
	 * bouton devient celui du formulaire englobant. Mesuré : le premier clic sur
	 * « Ajouter » a validé toute la colonne des prix au lieu d'accepter la
	 * suggestion. Le clic est donc porté par le JS, qui poste à part.
	 */
	private function getSuggestionButton(\structure\Structure $eStructure, Quotation $eQuotation, \product\Product $eProduct, string $status, string $label): string {

		$class = 'btn btn-sm btn-outline-primary';

		$call = 'QuotationSuggestion.answer(this, '.$eStructure['id'].', '.$eQuotation['id'].', '.$eProduct['id'].', \''.$status.'\')';

		return '<button type="button" class="'.$class.'" onclick="'.$call.'">'.$label.'</button>';

	}

	/**
	 * Le nom d'un produit rattaché, sa famille comprise quand il est une variante.
	 *
	 * Deux variantes d'une même famille peuvent être rattachées à la même cotation, et rien ne
	 * les distinguerait sans cela : mesuré, deux « Aillet » du même producteur sous la cotation
	 * Aillet. C'est le nom que la reconnaissance lit, posé par `SuggestionLib::addProducts()` :
	 * un producteur ne doit pas voir une graphie et le rattachement en employer une autre.
	 */
	private function getProductName(\product\Product $eProduct): string {
		return encode($eProduct['recognitionName']);
	}

	/**
	 * Le détachement d'un produit, sur sa ligne.
	 *
	 * `btn-color-primary` et non `btn-outline-danger` : vingt-sept anneaux rouges
	 * dans une colonne pour un geste qui demande de toute façon confirmation.
	 */
	/**
	 * L'unité d'un produit rattaché, à côté de son nom.
	 *
	 * Muette quand le produit n'en a pas : une parenthèse vide se lit comme une
	 * donnée manquante alors qu'elle ne manque à personne.
	 */
	private function getProductUnit(\product\Product $eProduct): string {

		$unit = $eProduct['unit']['singular'] ?? NULL;

		// Entre parenthèses : sans elles « Épinard kg » se lit comme un nom de produit
		// en deux mots, et l'unité passe pour une partie du nom.
		return ($unit === NULL) ? '' : '<span class="quotation-source-unit">('.encode($unit).')</span>';

	}

	private function getDetachButton(\structure\Structure $eStructure, Quotation $eQuotation, \product\Product $eProduct): string {

		$call = 'QuotationSuggestion.answer(this, '.$eStructure['id'].', '.$eQuotation['id'].', '.$eProduct['id'].', \''.Product::REFUSED.'\')';

		$confirm = s("{value} ne comptera plus dans le prix de cette cotation. Continuer ?", ['value' => encode($eProduct['name'])]);

		// Le bouton vit dans un menu sombre, et `btn-transparent-light` est la variante
		// du socle pour un fond sombre : icône blanche sur un voile clair.
		return '<button type="button" class="btn btn-only-icon btn-xs btn-transparent-light" '.
			'data-confirm="'.encode($confirm).'" '.
			'onclick="'.$call.'">'.\Asset::icon('trash').'</button>';

	}

	/**
	 * Le panneau de rattachement d'une cotation.
	 *
	 * Deux listes et non une : les produits qui portent l'espèce de la cotation,
	 * puis ceux qui n'en portent aucune. Les seconds ne sont jamais cochés d'avance
	 * — 42 % des produits n'ont pas d'espèce, et deviner à partir du nom se trompe
	 * plus souvent qu'il n'aide (« Chou » n'est pas « Chou blanc »).
	 */
	public function updateProducts(\structure\Structure $eStructure, Quotation $eQuotation, \Collection $cProduct, \Collection $cUnit, \Collection $cPlant): \Panel {

		$form = new \util\FormUi();

		$body = $form->openAjax('/quotation/suggestion:doUpdateProducts');
			$body .= $form->hidden('id', $eStructure);
			$body .= $form->hidden('quotation', $eQuotation);

			if($cProduct->notEmpty()) {

				$body .= \main\DesignUi::getCallout('info', s("Cochez les produits que vous vendez sous cette cotation.<br/>Leur tarif servira à calculer votre prix."));

				$body .= '<div class="quotation-attach">';

					foreach($cProduct as $eProductCandidate) {
						$body .= $this->getProductChoice($form, $eProductCandidate);
					}

				$body .= '</div>';

			} else {

				$body .= '<p>'.s("Aucun de vos produits ne porte l'espèce de cette cotation. Vous pouvez tout de même en rattacher un.").'</p>';

			}

			// L'autocomplétion propose exactement ce que le rattachement accepte :
			// unité convertible, et espèce de la cotation ou espèce indéterminée. Ces
			// derniers viennent après, en seconde intention — un produit sans espèce
			// n'est pas retenu parce qu'il correspond, mais parce que rien ne permet
			// de l'écarter.
			$body .= $this->getProductSearch($form, $eStructure, $cProduct, $cUnit, $cPlant);

			$body .= $form->submit(s("Enregistrer"));

		$body .= $form->close();

		return new \Panel(
			id: 'panel-quotation-products',
			title: encode($eQuotation['name']),
			body: $body
		);

	}

	/**
	 * Le champ qui rattache un produit absent de la liste.
	 *
	 * Les produits déjà proposés en sont exclus : les voir deux fois, cochés d'un
	 * côté et proposés de l'autre, ferait douter de ce que vaut la case cochée.
	 */
	private function getProductSearch(\util\FormUi $form, \structure\Structure $eStructure, \Collection $cProduct, \Collection $cUnit, \Collection $cPlant): string {

		['query' => $query, 'results' => $results] = $form->autocomplete(
			'product[]',
			'/product/product:query',
			[
				'structure' => $eStructure['id'],
				'exclude' => implode(',', $cProduct->getIds()),
				'distribution' => \product\Product::PRODUCTION,
				'unit' => implode(',', $cUnit->getIds()),
				'plant' => implode(',', $cPlant->getIds()),
			],
			NULL,
			[],
			FALSE,
			FALSE,
			['placeholder' => s("Tapez un nom de produit")]
		);

		// Hors de $form->group() : le champ occupe toute la largeur du panneau, comme
		// les cartes au-dessus. Dans un groupe, il se serait rangé dans la colonne de
		// droite, sous un libellé absent.
		$h = '<h4>'.s("Ajouter un autre produit").'</h4>';

		$h .= '<div class="quotation-attach-search">';
			$h .= $form->inputGroup($form->addon(\Asset::icon('box')).$query);
			$h .= $results;
		$h .= '</div>';

		return $h;

	}

	private function getProductChoice(\util\FormUi $form, \product\Product $eProduct): string {

		$h = '<label class="quotation-attach-item">';

			$h .= $form->inputCheckbox('product[]', $eProduct['id'], ['checked' => $eProduct['attached']]);

			$h .= \product\ProductUi::getVignette($eProduct, '2rem');

			$h .= '<div>';
				// Le nom de la famille est ajouté par getName() quand celui de la variante ne le porte
				// pas : deux variantes de familles différentes peuvent porter le même nom, et c'est ici
				// que le producteur choisit. La sélection de getProductsForQuotation() charge déjà
				// `variantOf` et `variants` pour la reconnaissance, donc aucune requête de plus.
				$h .= '<div>'.$eProduct->getName('html', withPrincipal: TRUE).'</div>';
				$h .= '<span class="quotation-entry-unit">'.encode($eProduct['unit']['singular'] ?? '').'</span>';

				// Un produit déjà pris par une autre cotation ne se coche pas sans
				// conséquence : le dire évite de croire à un doublon.
				if($eProduct['eQuotationOther']->notEmpty()) {
					$h .= '<div class="quotation-ignored">'.s("Actuellement rattaché à {value}", encode($eProduct['eQuotationOther']['name'])).'</div>';
				}

			$h .= '</div>';

		$h .= '</label>';

		return $h;

	}

	private function getPriceCell(\util\FormUi $form, Quotation $eQuotation, string $type, bool $vat): string {

		$eSuggestion = $eQuotation[($type === Suggestion::PRIVATE) ? 'eQuotationSuggestionPrivate' : 'eQuotationSuggestionPro'];

		$state = $eQuotation[($type === Suggestion::PRIVATE) ? 'statePrivate' : 'statePro'] ?? NULL;

		$tracked = (($eQuotation['tracked'] ?? FALSE) and ($eQuotation['trackable'] ?? FALSE));

		// Le prix vient-il des produits ? Une seule question, posée une fois : elle
		// décide du libellé et de la couleur. Les séparer — le texte sur le suivi, la
		// couleur sur l'état — donnait deux « d'après vos produits » de teintes
		// différentes sur la même page.
		$origin = ($tracked or ($state['state'] ?? NULL) === 'proposed');

		// L'état de confirmation n'habille pas un prix suivi : le vert dit « confirmé
		// et frais », or ce prix-là ne se confirme pas, il se recalcule. Deux lignes
		// portant la même mention « d'après vos produits » se retrouvaient l'une
		// cerclée de vert, l'autre non, selon une horloge qui ne les concerne plus.
		$h = '<div class="quotation-price'.(($state === NULL or $tracked) ? '' : ' is-'.$state['state']).($origin ? ' is-origin' : '').($tracked ? ' is-tracked' : '').'">';

			// Ce que la structure a déclaré, et rien d'autre. La proposition tirée des
			// produits et des catalogues n'entre dans le champ que sous suivi
			// automatique : ailleurs, un chiffre prérempli se lit comme un prix qu'on
			// pratique, alors que c'est une moyenne entre produits que personne n'a
			// jamais facturée. Elle reste affichée sous le champ.
			$proposed = $eSuggestion->notEmpty() ? round((float)$eSuggestion['price'], 2) : NULL;

			if($proposed === NULL and $tracked) {
				$proposed = $eQuotation[($type === Suggestion::PRIVATE) ? 'proposalPrivate' : 'proposalPro'];
			}

			$guard = $eQuotation[($type === Suggestion::PRIVATE) ? 'guardPrivate' : 'guardPro'] ?? NULL;

			// Le suivi automatique prend la main sur le prix : le champ se lit mais ne
			// se corrige plus. `readonly` et non `disabled` — un champ désactivé n'est
			// pas posté, et le prix disparaîtrait de la saisie suivante.
			$attributes = [
				'step' => '0.01',
				'min' => 0,
			];

			if($tracked) {
				$attributes['readonly'] = 'readonly';
				// La classe et non l'attribut : le champ prend l'allure d'un champ
				// désactivé du socle et reste posté.
				$attributes['class'] = 'disabled';
				// `readonly` bloque la frappe mais laisse le champ dans l'ordre de
				// tabulation, et un champ qu'on ne peut pas corriger n'a rien à y faire.
				$attributes['tabindex'] = '-1';
			} else {
				// Sélectionner au focus : le champ est prérempli, et corriger un prix
				// commence toujours par effacer ce qui s'y trouve.
				$attributes['onfocus'] = 'this.select()';
			}

			if($guard !== NULL) {
				$attributes['data-guard-min'] = $guard['min'];
				$attributes['data-guard-max'] = $guard['max'];
				// onchange et non oninput : à la frappe, le montant est incomplet à chaque
				// caractère — un prix de 12 € déclenche l'alerte au « 1 » et au « 2 »
				// avant de la retirer. L'avertissement porte sur une valeur saisie, pas
				// sur une valeur en cours de saisie.
				$attributes['onchange'] = 'QuotationSuggestion.checkPrice(this)';
			}

			// L'intitulé de la colonne, répété dans la cellule et masqué tant que
			// l'en-tête est là pour le dire. En dessous de 992px les prix passent sous
			// le nom de la cotation : l'en-tête ne les surplombe plus, et « € TTC » ne
			// dit que l'assiette, pas le circuit de vente.
			$h .= '<div class="quotation-price-label">'.($type === Suggestion::PRIVATE ? s("Vente directe") : s("Vente en magasin")).'</div>';

			// data-wrapper : c'est lui que lime.js cherche pour poser le message d'erreur
			// sous le champ fautif (`[data-wrapper~="price[<cotation>_<canal>]"]`). Sans
			// lui, le fail nommé par buildIndex() retombe dans le bandeau global, qui
			// annonce « ce prix n'est pas valide » sans dire lequel — sur deux cent
			// cinquante-huit champs, autant ne rien dire.
			$h .= '<div class="quotation-price-field" data-wrapper="price['.$eQuotation['id'].'_'.$type.']">';

				// La baguette dans le champ lui-même : le prix suivi se distingue d'un prix
				// saisi au premier coup d'œil, sans avoir à relier la ligne à l'interrupteur
				// qui se trouve deux colonnes plus loin. Posée hors du flux, elle ne
				// déplace rien — l'entrée est de toute façon en lecture seule.
				if($tracked !== FALSE) {
					$h .= '<span class="quotation-price-magic">'.\Asset::icon('magic').'</span>';
				}

				$h .= $form->inputGroup(
					$form->number('price['.$eQuotation['id'].'_'.$type.']', $proposed, $attributes).
					// La mention de TVA est répétée sur chaque ligne : l'en-tête est loin
					// dès qu'on descend dans le tableau, et confondre un prix HT avec un
					// TTC fausse la saisie de vingt pour cent sans que rien ne le signale.
					// L'unité après l'assiette : c'est elle qui décide du montant à saisir.
					// Un prix au kilo tapé sur une cotation à la pièce ne produit aucune
					// erreur, il fausse la médiane en silence.
					$form->unit('€ '.($vat ? '<small>'.($type === Suggestion::PRIVATE ? s("TTC") : s("HT")).'</small> ' : '').'<small class="color-muted">/ '.encode($eQuotation['unit']['short'] ?? $eQuotation['unit']['singular']).'</small>')
				);
			$h .= '</div>';

			// Le champ est vide mais ce que disent les produits n'est pas perdu : le
			// chiffre passe sous le champ, nommé pour ce qu'il est. Sans lui, la mention
			// « d'après vos produits » légendait une case vide.
			$h .= $this->getPriceState(
				$state,
				($eQuotation['cQuotationProduct'] ?? new \Collection())->count(),
				$origin,
				($proposed === NULL) ? $eQuotation[($type === Suggestion::PRIVATE) ? 'proposalPrivate' : 'proposalPro'] : NULL
			);

			// Sous la ligne du champ et non dedans, sinon le message se rangerait à
			// côté de l'unité. Posé vide et rempli par le JS — le rendre côté serveur
			// supposerait de connaître la valeur avant qu'elle soit saisie —, mais le
			// texte voyage depuis le serveur pour rester traduisible.
			// Deux textes et non un : « vérifiez votre saisie » ne dit pas dans quel sens
			// regarder, alors que c'est la seule chose qui aide — un zéro de trop et un
			// zéro de moins ne se relisent pas de la même façon.
			if($guard !== NULL) {
				$h .= '<div class="quotation-guard" '.
					'data-message-low="'.encode(s("Votre prix semble anormalement bas, veuillez vérifier votre saisie")).'" '.
					'data-message-high="'.encode(s("Votre prix semble anormalement haut, veuillez vérifier votre saisie")).'"></div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que le prix raconte de lui-même, sous le champ.
	 *
	 * Trois états et trois gestes : un prix confirmé n'appelle rien, un prix périmé
	 * demande d'être reconfirmé, un prix proposé attend qu'on le valide. Ce qui
	 * permet de s'organiser, c'est la durée **restante**, pas la date de la
	 * dernière confirmation — celle-ci se déduisait de l'autre et faisait lire deux
	 * durées là où une seule décide de quelque chose.
	 *
	 * `$origin` est décidé par l'appelant, qui en tire aussi la classe de la
	 * cellule : le libellé et la couleur doivent dire la même chose.
	 */
	private function getPriceState(?array $state, int $products, bool $origin = FALSE, ?float $proposal = NULL): string {

		if($state === NULL) {
			return '';
		}

		if($origin and $proposal !== NULL) {

			// Le prix que les produits donnent, quand il n'est pas dans le champ. Écrit
			// et non seulement annoncé : « d'après vos produits » sans le chiffre ne
			// dit pas ce qu'il y a à reprendre.
			$text = p(
				"{price} d'après votre produit",
				"{price} d'après vos produits",
				$products,
				['price' => \util\TextUi::money($proposal)]
			);

		} else if($origin) {

			$text = p("d'après votre produit", "d'après vos produits", $products);

		} else if($state['state'] === 'expired') {

			$text = s("périmé {age}", ['age' => $this->getDelay($state['age'])]);

		} else {

			$text = s("valable {remaining}", [
				'remaining' => $this->getRemaining($state['remaining']),
			]);

		}

		return '<div class="quotation-price-state">'.$text.'</div>';

	}

	/**
	 * Une ancienneté en semaines dès qu'elle en fait une : « il y a 35 jours » se
	 * recompte de tête, « il y a 5 semaines » se lit.
	 */
	private function getDelay(int $days): string {

		if($days < 7) {
			return ($days <= 1) ? s("aujourd'hui") : s("il y a {value} jours", $days);
		}

		if($days < 60) {
			return p("il y a {value} semaine", "il y a {value} semaines", (int)round($days / 7));
		}

		return p("il y a {value} mois", "il y a {value} mois", (int)round($days / 30));

	}

	private function getRemaining(int $days): string {

		return ($days < 14) ?
			p("{value} jour", "{value} jours", $days) :
			p("{value} semaine", "{value} semaines", (int)round($days / 7));

	}

	/**
	 * Les filières de relevés que la structure renseigne.
	 *
	 * La date de réponse part avec le formulaire : c'est elle qui distingue « a
	 * choisi » de « pas encore demandé », une liste vide ne pouvant pas le dire.
	 */
	public function updateSettings(\structure\Structure $eStructure, \Collection $cSector, array $followed): \Panel {

		$eConfiguration = $eStructure->conf(Configuration::class);

		$form = new \util\FormUi();

		$h = $form->openAjax('/quotation/suggestion:doUpdateSettings', ['autocomplete' => 'off']);

			$h .= $form->hidden('id', $eConfiguration);
			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('quotationSectorsAt', \Clock::datetime());

			$h .= $form->group(SectorUi::getFollowLabel(), SectorUi::getFollowField($form, $cSector, $followed));

			$h .= $form->dynamicGroup($eConfiguration, 'quotationAlert');

			$h .= $form->group(
				s("Région de référence"),
				$form->select('viewQuotationRegion', ['' => s("Déduite de mon code postal")] + QuotationSetting::getRegions(), $eStructure->getView('viewQuotationRegion') ?? '', ['required' => TRUE]),
				['wrapper' => 'viewQuotationRegion']
			);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-quotation-update',
			title: s("Paramétrer les relevés de prix"),
			body: $h
		);

	}

}
?>
