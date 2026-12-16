<?php
namespace selling;

/**
 * Les deux écrans de la fusion et le bandeau qu'elle laisse derrière elle.
 *
 * Le geste part de la fiche qui disparaît : on cherche celle qui restera, puis on compose la fiche
 * finale champ par champ. Direction 1A et 2B de la planche, arbitrées le 2026-09-05 ; le sens a été
 * retourné le 06/09, pour que le menu ne propose la fusion que sur une fiche qui peut être absorbée.
 */
class CustomerMergeUi {

	public function __construct() {
		\Asset::js('selling', 'customerMerge.js');
	}

	/**
	 * Étape 1 · choisir la fiche qui restera.
	 *
	 * Les fiches qui se ressemblent viennent en tête, parce que c'est le cas courant : on fusionne
	 * au moment où on constate le doublon, pas au terme d'une recherche.
	 */
	public function merge(Customer $eCustomerMerged, \Collection $cCustomer, bool $chosen): \Panel {

		$form = new \util\FormUi();

		// « Fusionner A avec B » se lit spontanément « A reçoit B ». C'est l'inverse ici, et le geste
		// est sans retour : le sens se dit avant de faire choisir, pas à l'écran suivant.
		$h = '<div class="util-block-info">';
			$h .= '<ul>';
				$h .= '<li>'.s("Ce client sera absorbé par celui que vous allez choisir ci-dessous, et il ne sera plus utilisable.").'</li>';
				$h .= '<li>'.s("Ses ventes, ses factures, ses règlements et ses e-mails rejoindront le client sélectionné.").'</li>';
			$h .= '</ul>';
		$h .= '</div>';

		$h .= '<div class="util-block-search">';

			$h .= $form->dynamicField($eCustomerMerged, 'id', function(\PropertyDescriber $d) use ($eCustomerMerged) {

				$d->name = 'kept';

				// La fiche d'où part le geste ne se propose pas comme sa propre destination : sans ce
				// défaut vide, le champ s'ouvre déjà rempli avec elle.
				$d->autocompleteDefault = fn(Customer $e) => new Customer();

				$d->attributes['id'] = 'customer-merge-search';
				$d->attributes['data-url'] = '/selling/customer:merge?id='.$eCustomerMerged['id'];
				$d->autocompleteDispatch = '#customer-merge-search';

			});

		$h .= '</div>';

		if($cCustomer->empty()) {

			if($chosen) {
				$h .= \main\DesignUi::getBlockEmpty(s("Il n'est pas possible de fusionner avec ce client"));
			} else {
				$h .= \main\DesignUi::getBlockEmpty(s("Aucun autre client ne partage l'adresse e-mail, le nom ou le téléphone de celui-ci"), s("Cherchez-le par son nom."));
			}

		} else {

			$h .= '<h3>'.($chosen ? s("Fiche choisie") : s("Fiches qui se ressemblent")).'</h3>';

			$h .= '<table class="tr-even">';
				$h .= '<tbody>';

					foreach($cCustomer as $eCustomerKept) {
						$h .= $this->getCandidate($eCustomerMerged, $eCustomerKept);
					}

				$h .= '</tbody>';
			$h .= '</table>';

		}

		return new \Panel(
			id: 'panel-customer-merge',
			title: s("Fusionner {value} dans…", encode($eCustomerMerged->getName())),
			body: $h
		);

	}

	/**
	 * Une fiche qui peut recevoir celle d'où part le geste.
	 *
	 * Une fiche que la fusion refuserait reste affichée, avec sa raison et, quand il existe, le geste
	 * qui la débloque : la faire disparaître de la liste laisserait l'utilisateur chercher un doublon
	 * qu'il voit, et l'y laisser sans geste le mettrait devant un choix impossible.
	 */
	protected function getCandidate(Customer $eCustomerMerged, Customer $eCustomerKept): string {

		$reason = $this->getRefusal($eCustomerMerged, $eCustomerKept);

		$h = '<tr>';

			$h .= '<td class="td-min-content">';
				$h .= $this->getNumber($eCustomerKept);
			$h .= '</td>';

			$h .= '<td>';

				$h .= '<b>'.encode($eCustomerKept->getName()).'</b>';

				$h .= '<div class="util-annotation">';
					$h .= join(' · ', array_filter([
						$eCustomerKept['email'] !== NULL ? encode($eCustomerKept['email']) : NULL,
						$eCustomerKept['phone'] !== NULL ? encode($eCustomerKept['phone']) : NULL,
						p("{value} vente", "{value} ventes", $eCustomerKept['nSale'])
					]));
				$h .= '</div>';

				if($reason !== NULL) {
					$h .= \main\DesignUi::getCallout('warning', $reason, 'mt-1 mb-0');
				}

			$h .= '</td>';

			$h .= '<td class="text-end td-min-content">';

				if($reason === NULL) {
					$h .= '<a href="/selling/customer:mergeCompose?id='.$eCustomerMerged['id'].'&kept='.$eCustomerKept['id'].'" class="btn btn-outline-primary">'.s("Continuer").'</a>';
				}

			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ce qui empêcherait cette fiche de recevoir l'autre.
	 *
	 * La cagnotte n'y figure plus : depuis que le geste part de la fiche absorbée, `acceptMerged()`
	 * ferme le menu en amont et l'écran ne s'ouvre pas. Une cagnotte sur la fiche qui reste ne gêne
	 * rien, elle lui appartient déjà.
	 */
	protected function getRefusal(Customer $eCustomerMerged, Customer $eCustomerKept): ?string {

		if($eCustomerKept->acceptMergeUser($eCustomerMerged) === FALSE) {
			return s("Les deux clients sont rattachés à un compte utilisateur, vous ne pouvez pas les fusionner. Détachez d'abord l'un des deux comptes.");
		}

		if($eCustomerKept['mergedTo']->notEmpty()) {
			return s("Cette fiche a elle-même été fusionnée avec une autre, elle ne peut plus rien absorber.");
		}

		if($eCustomerKept->acceptMergePass($eCustomerMerged) === FALSE) {
			return s("Cette fiche ne peut pas absorber {value}, dont un abonnement a encore des livraisons à faire.", encode($eCustomerMerged->getName()));
		}

		return NULL;

	}

	/**
	 * Étape 2 · composer la fiche finale.
	 *
	 * Seuls les champs qui diffèrent sont montrés : une fiche en porte une quarantaine, et les
	 * afficher tous ferait chercher les trois qui demandent une décision.
	 */
	public function mergeCompose(Customer $eCustomerKept, Customer $eCustomerMerged, array $differences, array $checked, \Collection $cPaymentMethod, \Collection $cCustomerGroup): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eCustomerMerged['id']);
		$h .= $form->hidden('kept', $eCustomerKept['id']);

		if($differences !== []) {

			// Une adresse tient sur quatre lignes : sans cet alignement, la ligne entière prend
			// la dernière d'entre elles pour repère et le libellé descend à son niveau.
			$h .= '<table class="tr-even td-vertical-align-top">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						$h .= '<th>'.$this->getColumnTitle($eCustomerKept, TRUE).'</th>';
						$h .= '<th>'.$this->getColumnTitle($eCustomerMerged, FALSE).'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					$h .= $this->getCreatedAt($eCustomerKept, $eCustomerMerged);

					foreach($differences as $property) {
						$h .= $this->getDifference($form, $eCustomerKept, $eCustomerMerged, $property, $checked[$property], $cPaymentMethod, $cCustomerGroup);
					}

				$h .= '</tbody>';

			$h .= '</table>';

		}

		// Deux fiches à fusionner portent souvent le même nom : le numéro est ce qui les distingue.
		$merged = $this->getNameWithNumber($eCustomerMerged);
		$kept = $this->getNameWithNumber($eCustomerKept);

		if($eCustomerMerged['documentsWaiting'] > 0) {
			$history = s("<b>Les ventes, les ventes à importer, les factures, les règlements et les e-mails</b> de {merged} rejoindront {kept}.", ['merged' => $merged, 'kept' => $kept]);
		} else {
			$history = s("<b>Les ventes, les factures, les règlements et les e-mails</b> de {merged} rejoindront {kept}.", ['merged' => $merged, 'kept' => $kept]);
		}

		$consequences = [
			['icon' => 'person-x', 'text' => s("{merged} disparaîtra de vos clients et ne pourra plus être utilisé.", ['merged' => $merged])],
			['icon' => 'receipt', 'text' => $history]
		];

		if($differences !== []) {
			$consequences[] = ['icon' => 'ui-checks', 'text' => p(
				"<b>{count} paramètre</b> diffère, et la fiche finale gardera celui que vous avez coché.",
				"<b>{count} paramètres</b> diffèrent, et la fiche finale gardera ceux que vous avez cochés.",
				count($differences),
				['count' => count($differences)]
			)];
		}

		$rest = [];

		if($differences === []) {
			$rest[] = s("Les deux clients ont les mêmes paramètres, et la fiche finale n'en perd aucun.");
		}

		if($eCustomerKept->getCategory() !== $eCustomerMerged->getCategory()) {
			$rest[] = s("{kept} garde son type de client, son nom et ses groupes.", ['kept' => $kept]);
		}

		// Le bloc dit « Définitif » avant le bouton : le confirm() du navigateur qui le
		// doublait redemandait ce que la liste vient de faire lire.
		$h .= \main\DesignUi::getWeigh(
			'danger',
			'union',
			s("Fusionner {merged} dans {kept}", ['merged' => $merged, 'kept' => $kept]),
			NULL,
			$consequences,
			$rest,
			FALSE
		);

		// Le même identifiant que l'étape 1 : `Lime.Panel.render()` repeint le panneau existant au
		// lieu d'en empiler un second, donc la composition remplace le choix au lieu de se poser
		// dessus, et il n'y a pas de retour en arrière à faire.
		return new \Panel(
			id: 'panel-customer-merge',
			back: '/selling/customer:merge?id='.$eCustomerMerged['id'],
			title: s("Composer la fiche finale"),
			dialogOpen: $form->openAjax('/selling/customer:doMerge', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Fusionner les clients maintenant"), ['data-waiter' => s("Fusion en cours"), 'class' => 'btn btn-danger'])
		);

	}

	/**
	 * Un intitulé de colonne nomme sa fiche et son sort.
	 *
	 * Le voile de `t-highlight` est à 2,75 % d'alpha : sur deux colonnes et trois lignes il ne dessine
	 * aucune bande, là où il en dessine une sur les vingt lignes d'un tableau comptable. C'est donc le
	 * mot qui désigne la colonne conservée, le voile ne fait que l'appuyer.
	 */
	protected function getColumnTitle(Customer $eCustomer, bool $kept): string {

		return
			$this->getNumber($eCustomer).
			'  '.
			($kept ? s("fiche conservée") : s("fiche absorbée"));

	}

	protected function getNumber(Customer $eCustomer): string {
		return '<span class="badge badge-reference">'.encode($eCustomer['number']).'</span>';
	}

	/**
	 * Chrome coupe la ligne devant un bloc en ligne même derrière une espace insécable : seul un
	 * conteneur insécable garde la pastille avec le dernier mot du nom, le reste du nom restant sécable.
	 */
	protected function getNameWithNumber(Customer $eCustomer): string {

		$words = explode(' ', $eCustomer->getName());
		$last = array_pop($words);

		$h = ($words === []) ? '' : '<b>'.encode(implode(' ', $words)).'</b> ';
		$h .= '<span class="util-unit"><b>'.encode($last).'</b> '.$this->getNumber($eCustomer).'</span>';

		return $h;

	}

	/** Une ligne qui ne s'arbitre pas : l'ancienneté des deux fiches éclaire les choix d'en dessous sans en être un. */
	protected function getCreatedAt(Customer $eCustomerKept, Customer $eCustomerMerged): string {

		$h = '<tr>';

			$h .= '<td>'.s("Date de création").'</td>';

			foreach([$eCustomerKept, $eCustomerMerged] as $position => $eCustomer) {
				$h .= '<td'.(($position === 0) ? ' class="t-highlight"' : '').'>'.\util\DateUi::numeric($eCustomer['createdAt'], \util\DateUi::DATE).'</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	protected function getDifference(\util\FormUi $form, Customer $eCustomerKept, Customer $eCustomerMerged, string $property, int $checked, \Collection $cPaymentMethod, \Collection $cCustomerGroup): string {

		$h = '<tr>';

			$h .= '<td>'.CustomerUi::p($property)->label.'</td>';

			foreach([$eCustomerKept, $eCustomerMerged] as $position => $eCustomer) {

				$h .= '<td'.(($position === 0) ? ' class="t-highlight"' : '').'>';
					$h .= '<label>';
						$h .= $form->inputRadio('merge['.$property.']', $eCustomer['id'], NULL, ($eCustomer['id'] === $checked) ? $eCustomer['id'] : NULL);
						$h .= ' '.$this->getValue($eCustomer, $property, $cPaymentMethod, $cCustomerGroup);
					$h .= '</label>';
				$h .= '</td>';

			}

		$h .= '</tr>';

		return $h;

	}

	/** Ce que l'utilisateur doit reconnaître, pas la valeur brute : un pays est un nom, pas un code. */
	protected function getValue(Customer $eCustomer, string $property, \Collection $cPaymentMethod, \Collection $cCustomerGroup): string {

		$empty = \util\TextUi::none();

		if(isset(CustomerMergeLib::ADDRESSES[$property])) {
			return $this->getAddress($eCustomer, $property) ?? $empty;
		}

		if($eCustomer->offsetExists($property) === FALSE) {
			return $empty;
		}

		$value = $eCustomer[$property];

		if($value instanceof \user\Country) {
			return $value->empty() ? $empty : encode(\user\Country::ask($value)['name']);
		}

		if($value instanceof \payment\Method) {
			return $value->empty() ? $empty : encode($cPaymentMethod[$value['id']]['name'] ?? $value['id']);
		}

		if($value instanceof \Element) {
			return $value->empty() ? $empty : encode($value['name'] ?? $value['email'] ?? $value['id']);
		}

		if($value === NULL or $value === '' or $value === []) {
			return $empty;
		}

		if($property === 'groups') {

			$names = [];

			foreach((array)$value as $group) {
				if($cCustomerGroup->offsetExists($group)) {
					$names[] = $cCustomerGroup[$group]['name'];
				}
			}

			return ($names === []) ? $empty : encode(join(', ', $names));

		}

		if(is_array($value)) {
			return encode(join(', ', $value));
		}

		if(is_bool($value)) {
			return $value ? s("Oui") : s("Non");
		}

		if($property === 'discount') {
			return \util\TextUi::pc($value);
		}

		return encode((string)$value);

	}

	/** Les quatre lignes d'une adresse sur une seule cellule, dans l'ordre où on les lit. */
	protected function getAddress(Customer $eCustomer, string $property): ?string {

		$lines = [];

		foreach(CustomerMergeLib::ADDRESSES[$property] as $line) {

			if($eCustomer->offsetExists($line) === FALSE or $eCustomer[$line] === NULL or $eCustomer[$line] === '') {
				continue;
			}

			$lines[] = encode($eCustomer[$line]);

		}

		return ($lines === []) ? NULL : join('<br/>', $lines);

	}

	/**
	 * Le bandeau d'une fiche absorbée.
	 *
	 * Il n'énumère pas ce qui a été déplacé : remarque de l'utilisateur le 2026-09-05, « le plus
	 * simple ». Il dit la fusion, sa date, la fiche conservée, et propose de l'ouvrir.
	 */
	public function getMerged(Customer $eCustomer): string {

		if($eCustomer['mergedTo']->empty()) {
			return '';
		}

		$h = '<div class="util-block-info">';

			$h .= '<div class="util-block-info-text">';
				$h .= s("Cette fiche a été fusionnée le {date} avec {value}.", [
					'date' => \util\DateUi::numeric($eCustomer['mergedAt'], \util\DateUi::DATE),
					'value' => '<b>'.encode($eCustomer['mergedTo']->getName()).'</b>, '.encode($eCustomer['mergedTo']['number'])
				]);
			$h .= '</div>';

			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.CustomerUi::url($eCustomer['mergedTo']).'" class="btn btn-secondary">'.s("Ouvrir la fiche conservée").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

}
?>
