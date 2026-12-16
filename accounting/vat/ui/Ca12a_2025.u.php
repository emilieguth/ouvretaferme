<?php
namespace vat;

/**
 * Rendu du formulaire 3517-AGR-SD CA12A/CA12AE, millésime 2025.
 *
 * Une classe de rendu par millésime, comme pour le calcul : d'un CERFA à l'autre des lignes
 * apparaissent, disparaissent et changent de numéro. Le millésime suivant étendra celle-ci et ne
 * surchargera que les cadres modifiés, ou la remplacera si l'écart est trop grand.
 *
 * Les numéros de case (0207, 0031…) sont les identifiants officiels du CERFA et servent de `name`
 * aux champs : c'est la même clé que celle produite par Ca12a_2025Lib::compute().
 */
class Ca12a_2025Ui extends CerfaUi {

	/**
	 * Le 3517-AGR ne porte pas de case « néant ».
	 */
	protected function getEmptyDeclaration(): string {

		return '';

	}

	protected function getFormId(): string {
		return 'cerfa-12a';
	}

	/**
	 * La ligne 14 additionne des écritures d'origines différentes, dont les avoirs de fournisseurs, et laisse à la
	 * structure les reversements qu'aucune écriture ne montre : son détail dit ce qui y est déjà compté.
	 */
	protected function getDetailFields(): array {
		return ['0600'];
	}

	protected function getFormNotices(array $collectedData): string {

		return $this->getDutyFreeNotice($collectedData).$this->getReverseChargeNotice();

	}

	/**
	 * La ligne 00 ne reçoit que les achats en franchise de l'article 275 du CGI (notice 3517-AGR-SD 2025, ligne 00),
	 * alors que `RawLib::dutyFreePurchase()` y porte tous les achats du compte 60 passés sans TVA. Tant que la case
	 * garde ce préremplissage, l'écran demande d'en retirer ce qui n'est pas en franchise. Le texte suit le millésime
	 * de la notice : l'article 275 est remplacé au 2027-01-01.
	 */
	protected function getDutyFreeNotice(array $collectedData): string {

		$value = round((float)($this->data['0037'] ?? 0), $this->precision);

		if($value <= 0 or $value !== round((float)($collectedData['0037'] ?? 0), $this->precision)) {
			return '';
		}

		$h = \main\DesignUi::getCallout('warning', s("La ligne 00 ne reçoit que les achats, acquisitions intracommunautaires et importations réalisés en franchise de taxe, selon l'article 275 du CGI. {siteName} la pré-remplit avec tous vos achats du compte 60 enregistrés sans TVA, soit <b>{value}</b>. Retirez-en ceux qui ne sont pas réalisés en franchise. En cas de doute, renseignez-vous auprès de votre service des impôts des entreprises (SIE).", [
			'value' => \util\TextUi::money($value, precision: $this->precision),
		]));

		return $h;

	}

	/**
	 * Les achats autoliquidés vont en ligne 9C pour les prestations et 13 pour les biens (`RawLib::intracomAcquisitionByNature()`).
	 * La notice 3517-AGR-SD 2025 envoie pourtant en ligne 12 trois cas que l'écriture ne distingue pas : le deuxième alinéa
	 * de l'article 283, 1 du CGI, l'article 283, 2 sexies et les prestataires établis hors de l'Union européenne.
	 */
	protected function getReverseChargeNotice(): string {

		$services = round((float)($this->data['0044-base'] ?? 0), $this->precision);
		$goods = round((float)($this->data['0031-base'] ?? 0), $this->precision);

		if($services <= 0 and $goods <= 0) {
			return '';
		}

		$lines = [];

		if($services > 0) {
			$lines[] = s("en ligne 9C pour les prestations de services, sur une base de <b>{value}</b>", ['value' => \util\TextUi::money($services, precision: $this->precision)]);
		}

		if($goods > 0) {
			$lines[] = s("en ligne 13 pour les biens, sur une base de <b>{value}</b>", ['value' => \util\TextUi::money($goods, precision: $this->precision)]);
		}

		$content = '<p>'.s("Vos achats autoliquidés sont déclarés {lines}. Trois cas doivent être déclarés en ligne 12 à la place :", [
			'lines' => implode(s(" et "), $lines),
		]).'</p>';
		$content .= '<ul>';
			$content .= '<li>'.s("un achat en France auprès d'un fournisseur qui n'y est pas établi, quand c'est vous qui payez la TVA à sa place ;").'</li>';
			$content .= '<li>'.s("un achat de déchets neufs d'industrie ou de matières de récupération ;").'</li>';
			$content .= '<li>'.s("un service acheté à un prestataire établi hors de l'Union européenne.").'</li>';
		$content .= '</ul>';
		$content .= '<p class="mb-0">'.s("{siteName} ne distingue pas ces cas : si un de vos achats en relève, déplacez sa base et sa taxe en ligne 12. En cas de doute, renseignez-vous auprès de votre service des impôts des entreprises (SIE).").'</p>';

		$h = \main\DesignUi::getCallout('warning', $content);

		return $h;

	}

	/**
	 * Les pièces qui peuvent être un prélèvement (`RawLib::getWithdrawals()`), listées sous la ligne 11 sans rien y
	 * ajouter. La ligne 11 est celle des livraisons à soi-même par son libellé (formulaire 3517-AGR-SD 10968*28), la
	 * notice 50452#25 n'ayant pas de rubrique propre. Pour une société, la taxe n'est due que sous la condition de
	 * l'article 173 de l'annexe II au CGI. Le GAEC a son propre texte, qui donne les deux lectures sans en choisir une et
	 * renvoie au SIE : l'associé d'un GAEC ne peut être mis, sur le plan fiscal, dans une situation inférieure à celle
	 * d'un chef d'exploitation (code rural et de la pêche maritime, art. L. 323-13), et aucun texte de TVA lu ne dit si
	 * la dispense de l'entreprise individuelle en relève. Pour une entreprise
	 * individuelle, le reversement va en ligne 14, lecture déduite du § 140 de BOI-TVA-DED-60-30-20200826, qui demande
	 * « une ligne particulière » sans nommer celle du 3517-AGR ; aucun texte lu ne traite le prélèvement qu'elle taxe
	 * malgré la dispense, que l'écran ne présente donc pas comme une erreur, et ne fait pas reverser en plus. La
	 * nourriture des salariés reste imposable (BOI-TVA-SECT-80-30-10-20220629, § 310).
	 */
	protected function getWithdrawalsNotice(): string {

		if($this->vatParameters['withdrawals']['pieces'] === []) {
			return '';
		}

		$end = '<p class="mb-0">'.s("Vous reportez vous-même ces montants sur les lignes qui conviennent. En cas de doute, renseignez-vous auprès de votre service des impôts des entreprises (SIE).").'</p>';

		if($this->vatParameters['withdrawals']['isIndividual']) {

			$intro = '<p>'.s("Ces écritures de l'année passent un produit au crédit contre votre compte de l'exploitant (108), sans passer par la banque ni par la caisse. Rien ne dit si ce sont des ventes encaissées sur votre compte personnel ou des produits que vous avez prélevés. Elles ne sont pas comptées sur cette ligne.").'</p>';

			$text = '<p>'.s("Ce que vous prélevez pour vos besoins normaux et ceux de votre famille à charge n'est pas taxé. La TVA que vous avez déduite sur ces produits, ou sur ce qui a servi à les produire, est alors à reverser en ligne 14.").'</p>';
			$text .= '<p>'.s("Si vous avez taxé un de ces prélèvements, déclarez-le en ligne 11, sur son prix de revient hors taxe, ou son prix d'achat hors taxe pour un bien acheté puis prélevé en l'état, retirez-le de la ligne de son taux s'il y figure, et ne reversez rien en ligne 14 pour lui.").'</p>';
			$text .= '<p>'.s("Les produits destinés à la nourriture de vos salariés restent imposables en ligne 11, sur la valeur des barèmes de salaire des ouvriers agricoles, sauf quand vos salariés prennent leurs repas avec vous et votre famille.").'</p>';

		} else if($this->vatParameters['withdrawals']['isGaec']) {

			$intro = '<p>'.s("Ces écritures de l'année passent un produit au crédit contre le compte courant d'un associé (455) ou le compte de l'exploitant (108), sans passer par la banque ni par la caisse. Rien ne dit si ce sont des ventes encaissées par un associé ou des produits qu'un associé a prélevés pour lui. Elles ne sont pas comptées sur cette ligne.").'</p>';

			$text = '<p>'.s("Dans un GAEC, un associé peut être traité comme un exploitant individuel, qui n'est pas taxé sur ce qu'il prélève pour ses besoins normaux et ceux de sa famille à charge. La TVA déduite sur ces produits, ou sur ce qui a servi à les produire, est alors à reverser en ligne 14.").'</p>';
			$text .= '<p>'.s("Il peut aussi être traité comme l'associé d'une société. Son prélèvement est alors à déclarer en ligne 11, sur son prix de revient hors taxe, ou son prix d'achat hors taxe pour un bien acheté puis prélevé en l'état, avec sa taxe quand ce bien ou ce qui a servi à le produire vous a ouvert droit à déduction, et à retirer de la ligne de son taux s'il y figure.").'</p>';
			$text .= '<p>'.s("Les produits destinés à la nourriture de vos salariés restent imposables en ligne 11, sur la valeur des barèmes de salaire des ouvriers agricoles, sauf quand vos salariés prennent leurs repas avec vous et votre famille.").'</p>';

			$end = '<p class="mb-0">'.s("Vous reportez vous-même ces montants sur les lignes qui conviennent. Renseignez-vous auprès de votre service des impôts des entreprises (SIE) avant de déclarer ces prélèvements.").'</p>';

		} else {

			$intro = '<p>'.s("Ces écritures de l'année passent un produit au crédit contre le compte courant d'un associé (455) ou le compte de l'exploitant (108), sans passer par la banque ni par la caisse. Rien ne dit si ce sont des ventes encaissées par un associé ou des produits qu'un associé a prélevés pour lui. Elles ne sont pas comptées sur cette ligne.").'</p>';

			$text = '<p>'.s("Un produit prélevé par un associé est une livraison à soi-même, à déclarer en ligne 11 :").'</p>';
			$text .= '<ul>';
				$text .= '<li>'.s("sur une base égale à son prix de revient hors taxe, ou à son prix d'achat hors taxe pour un bien acheté puis prélevé en l'état, et non à son prix de vente ;").'</li>';
				$text .= '<li>'.s("avec sa taxe, quand ce bien ou ce qui a servi à le produire vous a ouvert droit à déduction de la TVA, même si aucune TVA n'est inscrite dans l'écriture ;").'</li>';
				$text .= '<li>'.s("en le retirant de la ligne de son taux s'il y figure.").'</li>';
			$text .= '</ul>';

		}

		return $this->getWithdrawalsRow($intro, $text.$end);

	}

	/**
	 * Le 3517-AGR se lit en sept cadres, dans cet ordre.
	 */
	protected function getFrames(): string {

		return $this->getFrame($this->getGrossTax())
			.$this->getFrame($this->getDeductibleTax())
			.$this->getFrame($this->getNetTax())
			.$this->getFrame($this->getAssimilatedTaxes())
			.$this->getFrame($this->getExcises())
			.$this->getFrame($this->getSummary())
			.$this->getFrame($this->getRefund());

	}


	protected function getGrossTax(): string {

		$h = '<table class="vat-cerfa">';

			$h .= '<thead>';
				$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="4">'.s("I - DÉCOMPTE DE L'IMPÔT BRUT").'</th></tr>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Opérations non taxées").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Base HT").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $this->line('00', s("Achats en franchise"), '0037');
				$h .= $this->line('01', s("Exportations hors Union Européenne"), '0032');
				$h .= $this->line('02', s("Autres opérations non imposables"), '0033');
				$h .= $this->line('2A', s("Ventes à distance taxables dans un autre État membre au profit de personnes non assujetties"), '0047', auto: FALSE);
				$h .= $this->line('03', s("Livraisons intracommunautaires à destination d'une personne assujettie"), '0034');
				$h .= $this->line('3B', s("Livraisons d'électricité, de gaz naturel, de chaleur ou de froid non imposables en France"), '0029', auto: FALSE);
				$h .= $this->line('3C', s("Importations (autres que les produits pétroliers)"), '0052', auto: FALSE);
				$h .= $this->line('3D', s("Acquisitions intracommunautaires"), '0055', auto: FALSE);
			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<table class="vat-cerfa" data-chapter="1">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Opérations taxées").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Base HT").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Taxe due").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= $this->subtitle(s("Opérations réalisées en France métropolitaine"), 5);
				$h .= $this->taxedLine('04', s("Taux normal 20 %"), '0207', 20);
				$h .= $this->taxedLine('5A', s("Taux réduit 10 %"), '0151', 10);
				$h .= $this->taxedLine('5C', s("Taux réduit 5,5 %"), '0105', 5.5);

				$h .= $this->subtitle(s("Opérations réalisées dans les DOM"), 5);
				$h .= $this->taxedLine('06', s("Taux réduit 2,1 %"), '0100', 2.1, auto: $this->isVatDom());
				$h .= $this->taxedLine('07', s("Taux normal 8,5 %"), '0201', 8.5, auto: $this->isVatDom());

				$h .= $this->subtitle(s("Opérations à un autre taux (France métropolitaine ou DOM)"), 5);
				$h .= $this->taxedLine('08', s("Anciens taux"), '0900', auto: FALSE);
				$h .= $this->taxedLine('09', s("Taux particuliers"), '0950', $this->isVatDom() ? 1.75 : 2.1);

				$h .= $this->subtitle(s("Importations réalisées à compter du 1er janvier 2022"), 5);
				$h .= $this->taxedLine('I1', s("Taux normal 20 %"), '0210', 20, auto: FALSE);
				$h .= $this->taxedLine('I2', s("Taux réduit 10 %"), '0211', 10, auto: FALSE);
				$h .= $this->taxedLine('I3', s("Taux réduit 8,5 %"), '0212', 8.5, auto: FALSE);
				$h .= $this->taxedLine('I4', s("Taux réduit 5,5 %"), '0213', 5.5, auto: FALSE);
				$h .= $this->taxedLine('I5', s("Taux réduit 2,1 %"), '0214', 2.1, auto: FALSE);
				$h .= $this->taxedLine('I6', s("Taux réduit 1,05 %"), '0215', 1.05, auto: FALSE);

				$h .= $this->subtitle(s("Autres opérations"), 5);
				$h .= $this->taxedLine('9B', s("Achats d'électricité, de gaz naturel, de chaleur ou de froid imposables en France"), '0030', auto: FALSE);
				$h .= $this->taxedLine('9C', s("Achats de prestations de services auprès d'un assujetti non établi en France"), '0044');
				$h .= $this->taxedLine('10', s("Cessions d'immobilisations"), '0970');
				$h .= $this->taxedLine('11', s("Livraisons à soi-même"), '0980');
				$h .= $this->getWithdrawalsNotice();
				$h .= $this->taxedLine('12', s("Autres opérations imposables"), '0981', auto: FALSE);
				$h .= $this->taxedLine('13', s("Acquisitions intracommunautaires"), '0031');

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<table class="vat-cerfa">';
			$h .= '<tbody>';
				$h .= $this->line('14', s("TVA antérieurement déduite à reverser"), '0600');
				$h .= $this->line('4B', s("Sommes à ajouter"), '0602', auto: FALSE);
				$h .= $this->totalLine('15', s("TOTAL TVA BRUTE DUE (lignes 04 à 4B)"), '15-number', 2);
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	protected function getDeductibleTax(): string {

		$h = '<table class="vat-cerfa">';

			$h .= '<thead>';
				$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="4">'.s("II - DÉCOMPTE DE L'IMPÔT DÉDUCTIBLE").'</th></tr>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Biens et services ouvrant droit à déduction").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Taxe déductible").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $this->line('17', s("Biens constituant des immobilisations"), '0703');
				$h .= $this->line('18', s("Autres biens et services"), '0702');
				$h .= $this->line('19', s("Crédit antérieur non imputé et non remboursé"), '0058');
				// Les omissions rattrapées et la taxe des avoirs qui dépassent les ventes d'un taux (`Ca12a_2025Lib::collect()`)
				$h .= $this->line('20', s("Omissions ou compléments de déductions"), '0059', auto: array_key_exists('0059', $this->collectedData));
				$h .= $this->line('2B', s("Sommes à imputer"), '0603', auto: FALSE);

				// Ligne 20A - le coefficient est un pourcentage, pas un montant : il n'entre dans aucun
				// total et le CERFA n'imprime pas de code en face de lui
				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("20A").'</span></td>';
					$h .= '<td colspan="2">'.s("(1) Compte tenu, le cas échéant, du coefficient de taxation forfaitaire, en %").'</td>';
					$h .= $this->input('20A');
				$h .= '</tr>';

				$h .= $this->totalLine('21', s("TOTAL TVA DÉDUCTIBLE (17 + 18 + 19 + 20 + 2B)"), '21-number', 2);
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getNetTax(): string {

		$h = '<table class="vat-cerfa">';

			$h .= '<thead>';
				$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="4">'.s("III - DÉCOMPTE DE L'IMPÔT NET").'</th></tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $this->line('23', s("TVA due (ligne 15 – ligne 21)"), '8900');
				$h .= $this->line('24', s("Ou CRÉDIT (ligne 21 – ligne 15)"), '0705');
				$h .= $this->line('25', s("Total des acomptes versés (pénalités de retard exclues)"), '0018', auto: FALSE);
				$h .= $this->totalLine('28', s("Solde dû : si ligne 23 – (lignes 24 + 25) ≥ 0"), '28-number', 2);
				$h .= $this->totalLine('29', s("Ou Excédent de versement : si ligne 25 – ligne 23 ≥ 0"), '29-number', 2);
				$h .= $this->line('30', s("Solde excédentaire (lignes 24 + 29)"), '0020');
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre IV. Le 3517-AGR ne reprend que les taxes qui concernent l'agriculture : la liste est
	 * bien plus courte que celle de la CA3 ou du 3517-S.
	 */
	protected function getAssimilatedTaxes(): string {

		$h = '<table class="vat-cerfa" data-chapter="4">';

			$h .= '<thead>';
				$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="5">'.s("IV - DÉCOMPTE DES TAXES ASSIMILÉES").'</th></tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= $this->amountLine('31', s("Taxe sur le chiffre d'affaires des exploitants agricoles (CGI, art. 302 bis MB)"), '4220', auto: FALSE);
				$h .= $this->taxedLine('33', s("Taxe sur la publicité diffusée au moyen de documents imprimés, au taux de 1 %"), '4213', 1);
				$h .= $this->amountLine('34', s("Taxe spéciale due en cas de non-respect de l'engagement de conserver pendant 5 ans les parts de FCPR ou FCPI"), '4326', auto: FALSE);
				$h .= $this->amountLine('35', s("Taxe due par les employeurs de main-d'œuvre étrangère"), '4314', auto: FALSE);
				$h .= $this->getElectricityNetworks();

				$h .= $this->subtitle(s("Redevances sanitaires"), 5);
				$h .= $this->amountLine('50A', s("Redevance sanitaire d'abattage"), '4253', auto: FALSE);
				$h .= $this->amountLine('50B', s("Redevance sanitaire de découpage"), '4254', auto: FALSE);
				$h .= $this->amountLine('51', s("Redevance sanitaire pour le contrôle de certaines substances et de leurs résidus"), '4247', auto: FALSE);
				$h .= $this->amountLine('52', s("Redevance sanitaire de première mise sur le marché des produits de la pêche ou de l'aquaculture"), '4248', auto: FALSE);
				$h .= $this->countedLine('53', s("Redevance sanitaire de transformation des produits de la pêche ou de l'aquaculture"), '4249', s("nombre de tonnes"), '4249-number', auto: FALSE);
				$h .= $this->countedLine('54', s("Redevance pour agrément des établissements du secteur de l'alimentation animale (125 € par établissement)"), '4250', s("nombre d'établissements"), '4250-number');

				$h .= $this->subtitle(s("Redevance phytosanitaire à la circulation intracommunautaire et à l'exportation"), 5);
				$h .= $this->amountLine('55', s("À la circulation intracommunautaire (PPE)"), '4273', auto: FALSE);
				$h .= $this->amountLine('56', s("À l'exportation"), '4274', auto: FALSE);

				$h .= $this->subtitle(s("Taxe sur les produits phytopharmaceutiques"), 5);
				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td>'.s("Base imposable au taux de 0,9 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("a").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321-a', $this->data['4321-a'] ?? 0, $this->attributes).'</td><td class="vat-cerfa-input"></td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td>'.s("Base imposable au taux de 0,1 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("b").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321-b', $this->data['4321-b'] ?? 0, $this->attributes).'</td><td class="vat-cerfa-input"></td>';
				$h .= '</tr>';
				$h .= $this->amountLine('56A', s("Total de la taxe sur les produits phytopharmaceutiques due (a x 0,9 % + b x 0,1 %)"), '4321');

				$h .= $this->subtitle(s("Taxe forfaitaire sur les ventes de métaux précieux, bijoux, objets d'art, de collection et d'antiquité"), 5);
				$h .= $this->taxedLine('57', s("Sur les ventes de métaux précieux, au taux de 11 %"), '4268', 11);
				$h .= $this->taxedLine('58', s("Sur les ventes de bijoux, objets d'art, de collection ou d'antiquité, au taux de 6 %"), '4270', 6);

				$h .= $this->subtitle(s("Contribution pour le remboursement de la dette sociale (CRDS), au taux de 0,5 %"), 5);
				$h .= $this->taxedLine('59', s("Sur les ventes de métaux précieux"), '4269', 0.5);
				$h .= $this->taxedLine('60', s("Sur les ventes de bijoux, objets d'art, de collection ou d'antiquité"), '4271', 0.5);

				$h .= $this->subtitle(s("Véhicules"), 5);
				$h .= $this->getHeavyVehicles();
				$h .= $this->amountLine('60A', s("Total de la taxe annuelle sur les véhicules lourds de transport de marchandises due (1a + 1b + 2a + 2b + 3)"), '4303');

				$h .= $this->amountLine('60B', s("Taxe annuelle sur les émissions de dioxyde de carbone des véhicules de tourisme"), '4323', auto: FALSE);
				$h .= $this->counters([
					s("Nombre de véhicules relevant du nouveau dispositif d'immatriculation (depuis le 1er mars 2020)"),
					s("Nombre de véhicules ne relevant pas du nouveau dispositif d'immatriculation (réception européenne, dont la première mise en circulation est intervenue à compter du 1er juin 2004 et non utilisés par le redevable avant le 1er janvier 2006)"),
					s("Nombre d'autres véhicules soumis à la taxe"),
					s("Nombre de véhicules exonérés dont la source d'énergie est l'électricité, l'hydrogène ou une combinaison des deux"),
					s("Nombre des autres véhicules exonérés"),
				], '4323');

				$h .= $this->amountLine('60C', s("Taxe annuelle sur les émissions de polluants atmosphériques des véhicules de tourisme"), '4313', auto: FALSE);
				$h .= $this->counters([s("Nombre de véhicules exonérés")], '4313-number');

				$h .= $this->amountLine('60D', s("Taxe annuelle incitative relative à l'acquisition de véhicules légers à faibles émissions"), '4335', auto: FALSE);
				$h .= $this->counters([
					s("Nombre de véhicules taxables (b du 1° de l'article L. 421-132-4)"),
					s("Nombre de véhicules légers taxables à faibles émissions (2° de l'article L. 421-132-4)"),
					s("Nombre de véhicules taxables ayant intégré la flotte au cours de l'année civile"),
					s("Nombre de véhicules loués à l'entreprise ou autrement mis à sa disposition pour une durée d'au moins une année"),
					s("Durée cumulée d'affectation à des fins économiques, au cours de l'année civile, des véhicules taxables loués ou autrement mis à disposition pour une durée inférieure à une année"),
				], '4335');

				$h .= $this->subtitle(s("Boissons non alcooliques"), 5);
				$h .= $this->countedLine('66', s("Contribution sur les boissons non alcooliques contenant des sucres ajoutés"), '4294', s("nombre d'hectolitres"), '4294-number', auto: FALSE);
				// Le tarif est lu sur la classe de calcul du millésime, comme sur les deux autres
				// formulaires : le 10968*28 ne l'imprime pas, et un écran qui annonce un tarif pendant
				// que le total en applique un autre est pire que pas de tarif du tout
				$h .= $this->countedLine('67', s("Contribution sur les boissons non alcooliques (CGI, art. 1613 quater II 1°), {value} € / hL", \util\TextUi::number($this->getLibClass()::NON_ALCOHOLIC_BEVERAGE_PRICE)), '4296', s("nombre d'hectolitres"), '4296-number');
				$h .= $this->countedLine('68', s("Contribution sur les boissons non alcooliques contenant des édulcorants de synthèse"), '4295', s("nombre d'hectolitres"), '4295-number', auto: FALSE);

				$h .= $this->totalLine('', s("TOTAL DES LIGNES 31 à 68 (à reporter ligne 40)"), 'total-taxes-assimilees', 3);

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Ligne dont le montant s'accompagne d'une quantité — tonnes, établissements, hectolitres.
	 *
	 * Le cadre IV du 3517-AGR n'a que cinq colonnes, une de moins que le gabarit basedLine() du
	 * socle : la grandeur saisie est donc nommée dans le libellé, faute d'une colonne pour la
	 * porter. C'est la forme qu'avaient déjà les lignes 54 et 67.
	 */
	protected function countedLine(string $number, string $label, string $field, string $countLabel, string $countField, bool $auto = TRUE): string {

		$h = '<tr>';
			$h .= $this->number($number, $auto);
			$h .= '<td>'.$label.' <span class="font-sm">('.$countLabel.')</span></td>';
			$h .= '<td class="vat-cerfa-identifier">'.$field.'</td>';
			$h .= $this->input($countField);
			$h .= $this->input($field);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Compteurs déclaratifs qui suivent une ligne de taxe sur les véhicules.
	 *
	 * Ils n'entrent dans aucun total et le CERFA ne leur donne pas de code : ils accompagnent le
	 * montant, que l'utilisateur calcule sur la fiche d'aide de l'administration.
	 */
	protected function counters(array $labels, string $field): string {

		$h = '';
		$single = (count($labels) === 1);

		foreach($labels as $index => $label) {

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="2">'.$label.'</td>';
				$h .= $this->input($single ? $field : $field.'-'.($index + 1));
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Ligne 60A : le CERFA ventile la taxe sur les véhicules lourds en cinq catégories, dont le
	 * total seul est reporté. Sans ces cinq cases, la ligne 60A resterait à zéro : elle est dérivée,
	 * donc verrouillée et recalculée à partir d'elles.
	 */
	protected function getHeavyVehicles(): string {

		$categories = [
			['1a', s("Véhicules à moteur isolés, PTAC inférieur à 27 t")],
			['1b', s("Véhicules à moteur isolés, PTAC supérieur ou égal à 27 t")],
			['2a', s("Ensembles articulés, PTRA inférieur à 39 t")],
			['2b', s("Ensembles articulés, PTRA supérieur ou égal à 39 t")],
			['3', s("Remorques de la catégorie O4")],
		];

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td colspan="4">';

				$h .= '<table class="vat-cerfa vat-cerfa-nested">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th class="vat-cerfa-title" colspan="2"></th>';
							$h .= '<th class="vat-cerfa-title">'.s("Nombre de véhicules").'</th>';
							$h .= '<th class="vat-cerfa-title">'.s("dont véhicules rail-route").'</th>';
							$h .= '<th class="vat-cerfa-title">'.s("Montant de la taxe").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';

					$h .= '<tbody>';

						foreach($categories as [$category, $label]) {

							$h .= '<tr>';
								$h .= '<td>'.$label.'</td>';
								$h .= '<td class="vat-cerfa-identifier">'.$category.'</td>';
								$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-'.$category.'-number', $this->data['4303-'.$category.'-number'] ?? 0, $this->attributes).'</td>';
								$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-'.$category.'-sub-number', $this->data['4303-'.$category.'-sub-number'] ?? 0, $this->attributes).'</td>';
								$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-'.$category.'-tax', $this->data['4303-'.$category.'-tax'] ?? 0, $this->attributes).'</td>';
							$h .= '</tr>';

						}

					$h .= '</tbody>';

				$h .= '</table>';

			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Cadre V, sur le même gabarit que les deux autres formulaires : chaque ligne porte son repère
	 * (X1, Y1, Z1…) et son code de télédéclaration, que l'utilisateur retrouve sur l'imprimé.
	 *
	 * Le 3517-AGR ajoute le gazole non routier agricole au 3517-S et place les majorations d'accise
	 * après lui plutôt qu'après chaque énergie — l'ordre suit celui du formulaire.
	 */
	protected function getExcises(): string {

		$h = '<table class="vat-cerfa vat-cerfa-excises" data-chapter="5">';

			// Les en-têtes vont dans un thead : hors de lui, la règle générique des cellules d'en-tête
			// l'emporte sur celle du titre de cadre, qui s'affiche alors en blanc sur blanc
			$h .= '<thead>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-chapter-title" colspan="12">'.s("V - CONSOMMATEURS D'ÉNERGIE : RÉGULARISATION D'ACCISE SUR LES ÉNERGIES").' <span class="vat-not-auto">'.s("Cette section est à remplir manuellement").'</span></th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th></th>';
					$h .= '<th colspan="7">'.s("Crédit d'accise sur les énergies").'</th>';
					$h .= '<th colspan="3">'.s("Versement d'accise sur les énergies").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="font-sm text-center">'.s("Crédit constaté (a)").'</td>';
					$h .= '<td class="font-sm text-center" colspan="3">'.s("Crédit imputé sur la TVA (dans la limite de la ligne 28) (b)").'</td>';
					$h .= '<td class="font-sm text-center" colspan="3">'.s("Reliquat de crédit à rembourser<br />(a-b)").'</td>';
					$h .= '<td class="font-sm text-center" colspan="3">'.s("Taxe due").'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
					$h .= '<td></td>';
					$h .= '<td></td>';
					$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
					$h .= '<td></td>';
					$h .= '<td></td>';
					$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
					$h .= '<td></td>';
					$h .= '<td></td>';
					$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $this->getExciseRows();
				$h .= $this->getExciseTotals();
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Ligne 35C - contribution des gestionnaires de réseaux publics d'électricité.
	 */
	protected function getElectricityNetworks(): string {

		return $this->amountLine('35C', s("Contribution due par les gestionnaires des réseaux publics d'électricité"), '4236', auto: FALSE);

	}

	protected function getExciseRows(): string {

		$h = '';

		$h .= $this->exciseLine(s("Accise sur l'électricité"), 'electricite', ['X1', '8100'], ['Y1', '8110'], ['Z1', '8120']);
		$h .= $this->exciseLine(s("Accise sur les gaz naturels"), 'gaz', ['X2', '8101'], ['Y2', '8111'], ['Z2', '8121']);
		$h .= $this->exciseLine(s("Accise sur les charbons"), 'charbon', ['X3', '8102'], ['Y3', '8112'], ['Z3', '8122']);
		$h .= $this->exciseLine(s("Accise sur les autres produits énergétiques"), 'others', ['XA', '8105'], ['YA', '8115'], NULL, strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur le gazole non routier agricole"), NULL, NULL, NULL, ['ZB', '8125'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur l’électricité"), 'electricite-majoration', ['M1', '8200'], ['M4', '8210'], ['M7', '8220'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les gaz naturels"), 'gaz-majoration', ['M2', '8201'], ['M5', '8211'], ['M8', '8221'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les charbons"), 'charbon-majoration', ['M3', '8202'], ['M6', '8212'], ['M9', '8222'], strong: TRUE);

		return $h;

	}

	/**
	 * Ligne TOTAL du cadre V. Chaque total tombe sous la colonne qu'il additionne : la colonne des
	 * crédits constatés a la sienne, et le total de l'accise due va bien sous « Taxe due ».
	 */
	protected function getExciseTotals(): string {

		return $this->exciseTotalLine([
			['X4', ['X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3'], 'X5'],
			['Y4', ['Y1', 'Y2', 'Y3', 'YA', 'M4', 'M5', 'M6'], 'Y5'],
			['Z4', ['Z1', 'Z2', 'Z3', 'ZB', 'M7', 'M8', 'M9'], 'Z5'],
		]);

	}

	protected function getSummary(): string {

		$h = '<table class="vat-cerfa">';

			$h .= '<thead>';
				$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="4">'.s("VI - RÉCAPITULATION").'</th></tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $this->line('36', s("Crédit de TVA (report de la ligne 30)"), '36-number');
				$h .= $this->line('37', s("Remboursement de crédit de TVA demandé au cadre VII"), '8002');
				$h .= $this->line('38', s("Crédit à reporter (lignes 36 – 37), à reporter ligne 19 de la prochaine déclaration"), '8003');
				$h .= $this->line('X5', s("Crédit d'accise sur les énergies imputé sur la TVA (report de la ligne X4)"), '8103');
				$h .= $this->line('Y5', s("Remboursement de reliquat d'accise demandé (report de la ligne Y4)"), '8113');
				$h .= $this->line('39', s("TVA nette due (ligne 28 – ligne X5)"), '8901');
				$h .= $this->line('40', s("Taxes assimilées (total des lignes 31 à 68)"), '40-number');
				$h .= $this->line('Z5', s("Total de l'accise sur les énergies dû (report de la ligne Z4)"), '8123');
				$h .= $this->totalLine('41', s("Total à payer (lignes 39 + 40 + Z5)"), '9992', 2);
			$h .= '</tbody>';

		$h .= '</table>';

		$h .= \main\DesignUi::getCallout('info', s("Une situation de TVA créditrice (ligne 36 servie) ne dispense pas du paiement des taxes assimilées déclarées ligne 40 et de l'accise sur les énergies déclarée ligne Z5."));

		return $h;

	}

	protected function getRefund(): string {

		$h = '<table class="vat-cerfa">';

			$h .= '<thead>';
				$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="4">'.s("VII - DEMANDE DE REMBOURSEMENT DES CRÉDITS DE TVA").'</th></tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= $this->line('42', s("Crédit remboursable dégagé à la clôture de l'année ou de l'exercice (ligne 24)"), 'reimburse-a');
				$h .= $this->line('43', s("Excédent de versement dégagé (ligne 29)"), 'reimburse-b');
				$h .= $this->line('44', s("Maximum remboursable (lignes 42 + 43)"), 'reimburse-c');
				$h .= '<tr>';
					$h .= $this->number('45', FALSE);
					$h .= '<td>'.s("Remboursement demandé").'</td>';
					$h .= $this->identifier('reimburse-d');
					$h .= '<td class="vat-cerfa-input" data-wrapper="reimburse-d">'.$this->form->number('reimburse-d', $this->data['reimburse-d'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
				$h .= $this->line('46', s("Crédit reportable (lignes 44 – 45)"), 'reimburse-e');
			$h .= '</tbody>';

		$h .= '</table>';

		$h .= $this->getRefundAction('reimburse-d');

		return $h;

	}

}
?>
