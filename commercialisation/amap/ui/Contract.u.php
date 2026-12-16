<?php
namespace amap;

/**
 * Le contrat d'un producteur sur une AMAP, vu du producteur : la liste, le tunnel d'ouverture, la
 * fiche et ses onglets.
 *
 * Un contrat couvre une **période** et ne retient aucune date : la grille de l'onglet Distributions
 * est donc une lecture, et le geste qui désigne ce qu'un producteur tient vit sur sa fiche, pour
 * toute la saison et donc pour tous ses contrats à la fois.
 */
class ContractUi {

	/** Les fiches du bloc Contrats de la fiche producteur, au-delà desquelles un lien mène à la liste. */
	const SHEET_CONTRACTS = 4;

	public function __construct() {
		\Asset::css('amap', 'contract.css');
		\Asset::js('amap', 'contract.js');
	}

	/**
	 * Les contrats se lisent des deux côtés du rattachement, sous la fiche du producteur pour le
	 * collectif et sous la page de l'AMAP pour la ferme, et c'est la structure de consultation qui dit
	 * lequel. Les autres constructeurs passent par ici et suivent.
	 */
	public static function url(\structure\Structure $eStructure, Producer $eProducer): string {

		if($eStructure['id'] === $eProducer['amap']['id']) {
			return ProducerUi::urlSheet($eProducer).'/contrats';
		}

		return ListUi::urlAmap($eStructure, $eProducer).'/contrats';

	}

	public static function urlCreate(\structure\Structure $eStructure, Producer $eProducer, ?string $profile = NULL): string {
		return self::url($eStructure, $eProducer).'/creer'.($profile !== NULL ? '?profile='.urlencode($profile) : '');
	}

	/**
	 * La première marche avec le profil déjà choisi coché, par où « Le type de contrat » ramène de la seconde.
	 */
	public static function urlCreateProfile(\structure\Structure $eStructure, Producer $eProducer, string $profile): string {
		return self::urlCreate($eStructure, $eProducer, $profile).'&etape=profil';
	}

	public static function urlArchive(Contract $eContract, string $side): string {
		return '/amap/contract:archive?id='.$eContract['id'].($side === Contract::AMAP ? '&origin=amap' : '');
	}

	public static function urlInvoice(Contract $eContract, string $period): string {
		return '/selling/invoice:createMonthly?structure='.$eContract['producer']['producer']['id'].'&contract='.$eContract['id'].'&period='.$period;
	}

	public static function urlRenew(Contract $eContract, Contract $eContractFrom = new Contract()): string {
		return '/amap/contract:renew?id='.$eContract['id'].($eContractFrom->notEmpty() ? '&from='.$eContractFrom['id'] : '');
	}

	public static function urlDuplicate(Contract $eContract, string $side): string {
		return '/amap/contract:duplicate?id='.$eContract['id'].($side === Contract::AMAP ? '&origin=amap' : '');
	}

	public static function urlPayment(\structure\Structure $eStructure, Contract $eContract): string {
		return self::urlContract($eStructure, $eContract).'/reglement';
	}

	public static function urlPublish(\structure\Structure $eStructure, Contract $eContract): string {
		return self::urlContract($eStructure, $eContract, 'publier');
	}

	public static function urlContract(\structure\Structure $eStructure, Contract $eContract, string $tab = '', string $success = ''): string {

		$url = self::url($eStructure, $eContract['producer']).'/'.$eContract['id'].($tab !== '' ? '/'.$tab : '');

		return $url.($success !== '' ? '?success='.urlencode($success) : '');

	}

	/* ------------------------------------------------------------------ la liste */

	public function getListTitle(\structure\Structure $eStructureProducer, Producer $eProducer, int $contracts, bool $create): string {

		// `util-title` aligne ses enfants sur leur milieu commun : la phrase de contexte rangée à
		// côté du bouton faisait donc flotter celui-ci entre la ligne du titre et elle, et la
		// poussait sous elle dès que le premier enfant prenait toute la largeur. Le titre et son
		// geste restent seuls dans la rangée, la phrase se lit dessous, à toutes les largeurs.
		// Un `h2` et non un `h1` : l'en-tête de l'écran porte déjà le titre, le nom de l'AMAP, et la
		// barre des trois écrans (`HeaderUi::getAmapTabs()`) passe entre eux. « Contrats » titre la
		// section sous l'onglet du même nom, sans compteur : le nombre qui compte est celui de chaque
		// contrat, ce qu'il attend (skill ui, « Une page à onglets garde en titre le nom de sa
		// rubrique »).
		//
		// Le nom du collectif n'est pas repris dans la phrase : l'en-tête de l'écran le porte déjà en
		// titre, juste au-dessus. Elle ne dit que ce qu'elle ajoute.
		//
		// ⚠️ **La phrase est une hypothèse, une seule ligne à changer.** Elle vient de l'arbitrage du
		// chantier, en relecture de ce lot, et tombe à la recette. Elle ne sort que sur une
		// liste qui porte des contrats, la vide portant déjà la sienne dessous, et seulement pour qui
		// ne gère pas la structure : au gestionnaire, elle ne dirait que l'écran.
		$sentence = ($eProducer['producer']->canManage() === FALSE and $contracts > 0);

		$h = \main\DesignUi::getTitle('h2', s("Contrats"), $create ? '<a href="'.self::urlCreate($eStructureProducer, $eProducer).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ouvrir un contrat").'</a>' : '', $sentence ? 'mb-0' : '');

		if($sentence) {
			$h .= '<div class="color-muted mb-1">'.s("Ici, vous suivez les contrats que les personnes qui gèrent votre structure ouvrent sur cette AMAP.").'</div>';
		}

		return $h;

	}

	/**
	 * La page des contrats : une fiche par brouillon et par contrat en cours ou à venir, ce qu'il
	 * attend dans ses rangées, et les terminés (`ContractLib::split()`). Tant qu'un terminé attend un
	 * geste, ils passent en tête dans leur tableau (`getListFinishedTable()`), au-dessus des fiches
	 * titrées « En cours et à venir » ; sinon les archivés restent au bas dans une pile repliée
	 * (`getListFinished()`). Le titre de la page est un `h2` côté producteur : les deux titres de la
	 * liste passent dessous.
	 *
	 * @param array<int, array{subscribers: int, places: int}> $finishedPlaces
	 */
	public function getList(\structure\Structure $eStructure, Producer $eProducer, \Collection $cContract, \Collection $cContractFinished, int $finishedOlder, bool $finishedAll, array $finishedPlaces, \Collection $cDistributionHeld, string $side, bool $create): string {

		if($cContract->empty() and $cContractFinished->empty() and $finishedOlder === 0) {
			return $this->getListEmpty($eStructure, $eProducer, $cDistributionHeld, $side, $create);
		}

		$url = self::url($eStructure, $eProducer);

		if(self::isFinishedAwaiting($cContractFinished)) {

			$tag = match($side) {
				Contract::PRODUCER => 'h3',
				Contract::AMAP => 'h2'
			};

			$h = $this->getListFinishedTable($eStructure, $cContractFinished, $finishedOlder, $finishedPlaces, $url, $side, FALSE, $tag);

			if($cContract->notEmpty()) {
				$h .= self::getListCurrentTitle($tag);
				$h .= $this->getListRecords($eStructure, $cContract, $cDistributionHeld, $side, match($side) {
					Contract::PRODUCER => 'h4',
					Contract::AMAP => 'h3'
				});
			}

			return $h;

		}

		$h = $this->getListRecords($eStructure, $cContract, $cDistributionHeld, $side, match($side) {
			Contract::PRODUCER => 'h3',
			Contract::AMAP => 'h2'
		});
		$h .= $this->getListFinished($eStructure, $cContractFinished, $finishedOlder, $finishedAll, $finishedPlaces, $url, FALSE);

		return $h;

	}

	/**
	 * Les fiches de la liste, ou ce qui dit qu'il n'y en a aucune au-dessus de la pile des archivés : la page
	 * Contrats et le bloc Contrats de la fiche du producteur (`getSheetBlock()`). `$tag` est le niveau du titre de
	 * chaque fiche, un sous celui qui coiffe la liste.
	 */
	protected function getListRecords(\structure\Structure $eStructure, \Collection $cContract, \Collection $cDistributionHeld, string $side, string $tag): string {

		if($cContract->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucun contrat en cours ni à venir"));
		}

		$h = '';

		foreach($cContract as $eContract) {
			$h .= $this->getListRecord($eStructure, $eContract, $cDistributionHeld, $side, $tag);
		}

		return $h;

	}

	/**
	 * La pile des contrats archivés, quand aucun terminé n'attend plus de geste
	 * (`isFinishedAwaiting()`) : une rangée lien chacun, et sous elles le lien vers les plus anciens
	 * quand elle en tait (`$older`), le même que sous le tableau. Il y est porté par une bande et non
	 * par `util-mores` : dans le pli, seules les rangées et les bandes portent le retrait qui les aligne
	 * sur le titre de la pile. Son résumé compte les plus anciens avec les rangées, comme « Archivés ».
	 * Rien quand elle n'a rien à montrer. Elle s'ouvre quand la page rend toute la pile (`?all=1`),
	 * qu'on vient de demander. `$producerShown` met le nom du producteur sur chaque rangée, pour la
	 * page du bureau où ils se mêlent.
	 *
	 * @param array<int, array{subscribers: int, places: int}> $places
	 */
	protected function getListFinished(\structure\Structure $eStructure, \Collection $cContract, int $older, bool $all, array $places, string $url, bool $producerShown): string {

		if($cContract->empty() and $older === 0) {
			return '';
		}

		$rows = '';

		foreach($cContract as $eContract) {
			$rows .= $this->getListFinishedRow($eStructure, $eContract, $places[$eContract['id']]['subscribers'], $producerShown);
		}

		if($older > 0) {
			$rows .= '<div class="util-deck-band">';
				$rows .= '<a href="'.$url.'?all=1" class="util-more">'.s("Afficher les contrats plus anciens").'</a>';
			$rows .= '</div>';
		}

		$count = $cContract->count() + $older;

		return '<div class="mt-3">'.DistributionUi::getDeckGroup(s("Contrats archivés"), p("{value} contrat", "{value} contrats", $count), $count, $rows, $all).'</div>';

	}

	/**
	 * Un contrat archivé dans la pile : son nom, sa période et ses adhérents, et le lien vers sa fiche.
	 * L'état est celui de toute la pile, que son titre dit. Seul un contrat publié s'archive
	 * (`Contract::acceptArchive()`) : chacun a sa période.
	 */
	protected function getListFinishedRow(\structure\Structure $eStructure, Contract $eContract, int $subscribers, bool $producerShown): string {

		$details = [];

		if($producerShown) {
			$details[] = encode($eContract['producer']['producer']['name']);
		}

		$details[] = self::getPeriod($eContract);
		$details[] = p("{value} adhérent", "{value} adhérents", $subscribers);

		$h = '<a href="'.self::urlContract($eStructure, $eContract).'" class="util-deck-row">';
			$h .= '<div class="util-deck-row-name">';
				$h .= encode($eContract['name']);
				$h .= '<div class="util-annotation">'.implode(', ', $details).'</div>';
			$h .= '</div>';
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Un terminé attend-il un geste, sa reconduction ou son archivage : le tableau des terminés passe
	 * alors en tête de la page.
	 */
	protected static function isFinishedAwaiting(\Collection $cContractFinished): bool {
		return $cContractFinished->contains(fn(Contract $eContract) => $eContract['finishedAs'] !== Contract::FINISHED_ARCHIVED);
	}

	/**
	 * Le titre des contrats en cours et à venir, sous le tableau des terminés, au même niveau que lui.
	 */
	protected static function getListCurrentTitle(string $tag): string {
		return \main\DesignUi::getTitle($tag, s("En cours et à venir"), class: 'mt-3');
	}

	/**
	 * Le tableau des contrats terminés, en tête de la page tant que l'un d'eux attend un geste : trois
	 * groupes dans l'ordre où les traiter, à reconduire, à archiver, archivés, chacun de la fin la plus
	 * récente à la plus ancienne. Un groupe sans rang n'a pas d'intertitre. Les archivés plus anciens
	 * que le tableau tait (`$older`) entrent dans le compteur de leur groupe, et le lien qui les rend
	 * se pose sous le tableau, hors de ses rangs : il allonge la liste, il n'en est pas un contrat. Le
	 * groupe de chaque contrat est posé par `ContractLib::split()` (`finishedAs`).
	 * Un contrat à la fois, comme la reconduction, aussi pour l'archivage (décidé le 2026-11-23) : le
	 * geste est au bout de chaque rang, sans case ni sélection. Sans `$tag`, le tableau n'a pas de
	 * titre, celui du bloc qui le contient le dit déjà.
	 *
	 * @param array<int, array{subscribers: int, places: int}> $places
	 */
	protected function getListFinishedTable(\structure\Structure $eStructure, \Collection $cContract, int $older, array $places, string $url, string $side, bool $producerShown, ?string $tag): string {

		$groups = [
			Contract::FINISHED_RENEW => s("À reconduire"),
			Contract::FINISHED_ARCHIVE => s("À archiver"),
			Contract::FINISHED_ARCHIVED => s("Archivés")
		];

		$h = ($tag === NULL) ? '' : \main\DesignUi::getTitle($tag, s("Contrats terminés"));

		$h .= '<div class="util-table util-table-middle util-table-stack util-table-stack-compact util-list-cards amap-contracts-finished">';

			$h .= '<div class="util-table-head hide-md-down">';
				$h .= '<div>'.s("Contrat").'</div>';
				$h .= '<div>'.s("Fin").'</div>';
				$h .= '<div class="text-end">'.s("Adhérents").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($groups as $finishedAs => $label) {

				$cContractGroup = $cContract->find(fn(Contract $eContract) => $eContract['finishedAs'] === $finishedAs, clone: FALSE);

				if($cContractGroup->empty()) {
					continue;
				}

				$count = $cContractGroup->count() + ($finishedAs === Contract::FINISHED_ARCHIVED ? $older : 0);

				$h .= '<div class="util-table-title">'.$label.' '.\main\DesignUi::getCounter($count).'</div>';

				foreach($cContractGroup as $eContract) {
					$h .= $this->getListFinishedTableRow($eStructure, $eContract, $places[$eContract['id']]['subscribers'], $side, $producerShown);
				}

			}

		$h .= '</div>';

		if($older > 0) {
			$h .= '<div class="util-mores">';
				$h .= '<a href="'.$url.'?all=1" class="util-more">'.s("Afficher les contrats plus anciens").'</a>';
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * Un rang du tableau des terminés : le contrat, lien vers sa fiche, sa fin, ses adhérents et le
	 * geste de son groupe. À reconduire, le rang prend le fond de ce qui attend un geste et
	 * « Reconduire » ; à archiver, « Archiver », qui ouvre le panneau du contrat, à qui peut archiver
	 * (le référent lit le rang sans le geste), et sous son nom le lien vers sa suite quand il en a une,
	 * dit par ses années (`ContractLib::fillRenewable()`) ; un archivé est atténué, avec « Bilan », qui
	 * ouvre l'onglet Bilan de sa fiche quand il en a un (`BalanceLib::fillBalanceByContracts()`). Parmi
	 * les rangs, seuls les noms qui attendent un geste sont en gras, au téléphone aussi
	 * (`amap-contracts-finished-quiet`).
	 *
	 * Côté producteur, un terminé qui n'est pas archivé dit sous son nom ce qu'il attend encore de lui,
	 * comme les rangées teintées d'une fiche : les adhérents à réinscrire d'un contrat à reconduire, et les
	 * cagnottes à recharger, avec le lien qui y mène (`ContractLib::fillAwaited()`, qui ne lit pas les
	 * archivés). `$producerShown` met le nom du producteur sous celui du contrat, pour la page du bureau
	 * où ils se mêlent.
	 */
	protected function getListFinishedTableRow(\structure\Structure $eStructure, Contract $eContract, int $subscribers, string $side, bool $producerShown): string {

		$details = [];

		if($producerShown) {
			$details[] = encode($eContract['producer']['producer']['name']);
		}

		if(
			$side === Contract::PRODUCER and
			$eContract['finishedAs'] !== Contract::FINISHED_ARCHIVED
		) {

			if($eContract['finishedAs'] === Contract::FINISHED_RENEW and $eContract['subscriptionsRenewable'] > 0) {
				$details[] = p("{value} adhérent à réinscrire", "{value} adhérents à réinscrire", $eContract['subscriptionsRenewable']);
			}

			if($eContract['walletsDue'] > 0) {
				$dueAt = ($eContract['walletsDueAt'] === NULL) ? '' : ' '.s("avant le {value}", \util\DateUi::numeric($eContract['walletsDueAt'], \util\DateUi::DATE));
				$details[] = '<a href="'.SubscriptionPaymentUi::url($eStructure, $eContract['producer'], 'wallet').'">'.p("{value} cagnotte à recharger", "{value} cagnottes à recharger", $eContract['walletsDue']).$dueAt.'</a>';
			}

		}

		if($eContract['finishedAs'] === Contract::FINISHED_ARCHIVE and $eContract['eContractNext']->notEmpty()) {
			$eContractNext = $eContract['eContractNext'];
			$details[] = '<a href="'.self::urlContract($eStructure, $eContractNext).'" class="util-unit">'.s("suite en {value}", Contract::getYears($eContractNext['startAt'], $eContractNext['endAt'])).'</a>';
		}

		$name = encode($eContract['name']);

		[$class, $name, $action] = match($eContract['finishedAs']) {
			Contract::FINISHED_RENEW => [
				' util-table-row-state util-deck-accent-todo',
				'<b>'.$name.'</b>',
				'<a href="'.self::urlDuplicate($eContract, $side).'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('copy').' '.s("Reconduire").'</a>'
			],
			Contract::FINISHED_ARCHIVE => [
				'',
				'<b>'.$name.'</b>',
				$eContract->assertArchive() ? '<a href="'.self::urlArchive($eContract, $side).'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('archive').' '.s("Archiver").'</a>' : ''
			],
			Contract::FINISHED_ARCHIVED => [
				' color-muted',
				'<span class="amap-contracts-finished-quiet">'.$name.'</span>',
				$eContract['hasBalance'] ? '<a href="'.self::urlContract($eStructure, $eContract, 'bilan').'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('clipboard-data').' '.s("Bilan").'</a>' : ''
			]
		};

		$h = '<div class="util-table-row'.$class.'">';
			$h .= '<div class="util-list-subject">';
				$h .= '<a href="'.self::urlContract($eStructure, $eContract).'">'.$name.'</a>';
				if($details !== []) {
					$h .= '<div class="util-annotation">'.implode(' · ', $details).'</div>';
				}
			$h .= '</div>';
			$h .= '<div data-label="'.s("Fin").'">'.\util\DateUi::numeric($eContract['endAt'], \util\DateUi::DATE).'</div>';
			$h .= '<div class="text-end" data-label="'.s("Adhérents").'">'.$subscribers.'</div>';
			$h .= '<div class="text-end util-table-stack-action">'.$action.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un contrat du moment, en fiche sous son titre, comme la fiche d'un produit : le titre porte son nom, lien vers
	 * le contrat, et son état ; la fiche, sa période et ce qui le situe, puis à droite le chiffre qui le résume
	 * (`getListFoot()`) ; hors de la fiche, la porte « Voir le contrat » en disque, dessous avant 992 px. Elle
	 * se nomme ainsi dans tous les états : la page mène aussi aux paramètres et aux distributions, pas seulement aux
	 * adhérents. Ce que le contrat attend du producteur ouvre la fiche, une rangée teintée par attente, son geste
	 * sous la valeur (`getListAwaited()`), et la période à choisir teinte la rangée Période. La fiche est la même des
	 * deux côtés et toujours ouverte : ce qu'elle porte se lit sans clic.
	 *
	 * Côté collectif, aucune attente : elles sont celles du producteur, et leurs gestes aussi, et la reconduction,
	 * que le collectif a aussi, se fait au tableau des terminés. `$tag` suit le titre sous lequel la liste se pose.
	 */
	protected function getListRecord(\structure\Structure $eStructure, Contract $eContract, \Collection $cDistributionHeld, string $side, string $tag): string {

		$url = self::urlContract($eStructure, $eContract);

		$items = $this->getListAwaited($eStructure, $eContract, $side);

		$period = ($eContract->hasPeriod() ? self::getPeriod($eContract) : s("dates à choisir")).'<div class="util-annotation">'.lcfirst(self::p('profile')->values[$eContract['profile']]).'</div>';

		if($side === Contract::PRODUCER and $eContract['periodReady']) {
			$items[] = self::getListAwaitedItem(s("Période"), $period, self::urlPeriod($eStructure, $eContract), s("Choisir la période"));
		} else {
			$items[] = \main\DesignUi::getRecordItem(s("Période"), $period);
		}

		if($eContract['subscriptionsUntil'] !== NULL) {
			$items[] = \main\DesignUi::getRecordItem(s("Souscriptions"), s("jusqu'au {value}", \util\DateUi::numeric($eContract['subscriptionsUntil'], \util\DateUi::DATE)));
		}

		if($eContract['nextDistribution']->notEmpty()) {
			$items[] = \main\DesignUi::getRecordItem(s("Prochaine distribution"), \util\DateUi::numeric($eContract['nextDistribution']['shopDate']['deliveryDate'], \util\DateUi::DATE));
		}

		// Une souscription prend une place par part quand sa formule porte sa quantité : sur un contrat
		// limité, les adhérents et les places ne se comptent plus pareil. Un contrat rempli, ou déjà
		// au-delà de ses places, ne dit pas « 13 sur 12 ».
		if($eContract['subscribersCount'] !== NULL and $eContract['places'] !== NULL) {
			$items[] = \main\DesignUi::getRecordItem(s("Places"), $eContract['placesFull']
				? s("complètes")
				: s("{taken} sur {places}", ['taken' => $eContract['placesTaken'], 'places' => $eContract['places']]));
		}

		$h = \main\DesignUi::getTitle(NULL, '<'.$tag.' class="util-record-title"><a href="'.$url.'">'.encode($eContract['name']).'</a> '.self::getBadge($eContract->getStageShown()).'</'.$tag.'>');

		$h .= '<div class="util-record-side mb-2">';
			$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.implode('', $items).'</ul>'.$this->getListFoot($eContract, $cDistributionHeld), fit: 'wide-narrow');
			$h .= '<div class="util-record-actions util-discs">';
				$h .= \main\DesignUi::getDiscLink(s("Voir le contrat"), 'file-earmark-text', ['href' => $url]);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le pied de la fiche : le chiffre du contrat mis en avant (`getListFigure()`), puis ce qui
	 * le situe. Un contrat publié qui a un montant signé dit ce qui en est livré, dans la phrase du
	 * bilan (`BalanceUi::getProducerFigures()`) et en barre ; un brouillon sans période dit les dates
	 * des distributions parmi lesquelles le producteur la choisira.
	 */
	protected function getListFoot(Contract $eContract, \Collection $cDistributionHeld): string {

		$h = '<div class="util-record-foot">';

			$h .= '<span class="util-record-label">'.$this->getListFigure($eContract, $cDistributionHeld).'</span>';

			if($eContract['status'] === Contract::DRAFT) {

				$cDistribution = self::getListDistributions($eContract, $cDistributionHeld);

				if($eContract->hasPeriod() === FALSE and $cDistribution->notEmpty()) {
					$h .= '<span class="util-annotation">'.s("du {start} au {end}", [
						'start' => \util\DateUi::numeric($cDistribution->first()['shopDate']['deliveryDate'], \util\DateUi::DATE),
						'end' => \util\DateUi::numeric($cDistribution->last()['shopDate']['deliveryDate'], \util\DateUi::DATE)
					]).'</span>';
				}

			} else if($eContract['signed'] > 0.0) {

				$h .= '<span class="util-annotation">'.s("{delivered} livrés, sur {signed} signés", ['delivered' => \util\TextUi::money($eContract['deliveredAmount']), 'signed' => \util\TextUi::money($eContract['signed'])]).'</span>';
				// Un report peut livrer au-delà du montant du jour : la barre s'arrête au bout.
				$h .= \main\DesignUi::getProgress([[$eContract['deliveredAmount'], 'secondary']], $eContract['signed']);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le chiffre qui résume le contrat, mis en avant dans le pied de la fiche, sans les bornes qui le
	 * situent. Un contrat publié dit ses adhérents. Un
	 * brouillon n'a ni adhérent ni montant : il dit les distributions sur lesquelles il porte, celles de
	 * sa période, ou sans période celles que le producteur tient.
	 */
	protected function getListFigure(Contract $eContract, \Collection $cDistributionHeld): string {

		if($eContract['status'] === Contract::DRAFT) {

			$cDistribution = self::getListDistributions($eContract, $cDistributionHeld);

			if($cDistribution->empty()) {
				return s("Aucune distribution posée");
			}

			$value = ['value' => '<span class="util-record-lead">'.$cDistribution->count().'</span>'];

			return $eContract->hasPeriod()
				? p("{value} distribution", "{value} distributions", $cDistribution->count(), $value)
				: p("{value} distribution posée", "{value} distributions posées", $cDistribution->count(), $value);

		}

		$value = ['value' => '<span class="util-record-lead">'.$eContract['subscribersCount'].'</span>'];

		return p("{value} adhérent", "{value} adhérents", $eContract['subscribersCount'], $value);

	}

	protected static function getListDistributions(Contract $eContract, \Collection $cDistributionHeld): \Collection {
		return $eContract->hasPeriod() ? $eContract['cDistribution'] : $cDistributionHeld;
	}

	/**
	 * Ce que le contrat attend du producteur, en rangées teintées en tête de sa fiche : ce qu'il y a à faire, ce
	 * qui le situe dessous, et le bouton de son geste sous la valeur. La signature n'a pas de bouton : la porte du
	 * contrat mène aux adhérents. La période à choisir teinte la rangée Période (`getListRecord()`). Les gestes
	 * mènent à des écrans que tout membre lit. Côté collectif, aucune rangée : ces gestes sont ceux du producteur.
	 * Un terminé n'a pas de fiche : sa reconduction est au tableau des terminés (`getListFinishedTable()`).
	 *
	 * @return string[]
	 */
	protected function getListAwaited(\structure\Structure $eStructure, Contract $eContract, string $side): array {

		$items = [];

		if($side === Contract::AMAP) {
			return $items;
		}

		if($eContract['walletsDue'] > 0) {
			$value = p("{value} cagnotte à recharger", "{value} cagnottes à recharger", $eContract['walletsDue']);
			if($eContract['walletsDueAt'] !== NULL) {
				$value .= '<div class="util-annotation">'.s("avant le {value}", \util\DateUi::numeric($eContract['walletsDueAt'], \util\DateUi::DATE)).'</div>';
			}
			$items[] = self::getListAwaitedItem(s("Cagnottes"), $value, SubscriptionPaymentUi::url($eStructure, $eContract['producer'], 'wallet'), s("Voir les cagnottes"));
		}

		if($eContract['subscriptionsToSign'] > 0) {
			$items[] = self::getListAwaitedItem(s("Signatures"), p("{value} adhérent à faire signer", "{value} adhérents à faire signer", $eContract['subscriptionsToSign']).'<div class="util-annotation">'.s("avant le {value}", \util\DateUi::numeric($eContract['signUntil'], \util\DateUi::DATE)).'</div>');
		}

		if($eContract['productsMissing']) {
			$items[] = self::getListAwaitedItem(s("Produits"), s("à ajouter"), self::urlContract($eStructure, $eContract, 'produits'), s("Ajouter les produits"));
		}

		return $items;

	}

	/**
	 * Une rangée qui attend, et sous sa valeur le bouton qui y répond quand il y en a un.
	 */
	protected static function getListAwaitedItem(string $label, string $value, string $url = '', string $action = ''): string {

		if($url === '') {
			return \main\DesignUi::getRecordItem($label, $value, class: 'util-record-item-todo');
		}

		return \main\DesignUi::getRecordItem($label, $value, '<a href="'.$url.'" class="btn btn-primary btn-sm">'.$action.'</a>', 'util-record-item-todo util-record-item-action-below');

	}

	protected function getListEmpty(\structure\Structure $eStructure, Producer $eProducer, \Collection $cDistributionHeld, string $side, bool $create): string {

		$title = match($side) {
			Contract::PRODUCER => s("Aucun contrat sur {value}", encode($eProducer['amap']['name'])),
			Contract::AMAP => s("Aucun contrat pour ce producteur")
		};

		// Un contrat ne s'ouvre que sur des dates tenues (`$readList`) : à qui peut les choisir, le bloc
		// mène au panneau, qui recharge l'écran.
		if(
			$side === Contract::PRODUCER and
			$cDistributionHeld->empty() and
			$eProducer->assertUpdateDates()
		) {

			$button = '<a href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin=tunnel" class="btn btn-primary">'.\Asset::icon('calendar-check').' '.s("Choisir mes dates").'</a>';

			return \main\DesignUi::getBlockEmpty($title, s("Votre contrat portera sur les distributions que vous livrez. Choisissez-les d'abord parmi celles de l'AMAP."), $button, cta: TRUE);

		}

		$text = ($side === Contract::PRODUCER and $create === FALSE)
			? s("Vos contrats apparaitront ici dès qu'une personne qui gère votre structure en ouvrira un.")
			: '';

		$h = \main\DesignUi::getBlockEmpty($title, $text);

		// Les cases restent hors du bloc, qui n'accueille qu'une rangée de `btn` (`DesignUi::getBlockEmpty()`).
		//
		// Chaque case répond à la question de la première marche, dont son profil dans l'adresse
		// dispense (`page/contract.p.php`) : elle mène à la période, des deux côtés.
		if($create and Contract::hasProfileChoice()) {

			$tiles = '';

			foreach(Contract::getProfilesCreate() as $profile) {

				$tile = \Asset::icon(match($profile) {
					Contract::SEASON_BASKET => 'basket',
					Contract::ORDER_BY_DATE => 'cart'
				});
				$tile .= '<div>'.self::getProfileTitle($profile, $side).'</div>';
				$tile .= '<span>'.self::getProfileLead($profile, $side).'</span>';

				$tiles .= \main\DesignUi::getTileLink('a', $tile, attributes: ['href' => self::urlCreate($eStructure, $eProducer, $profile)]);

			}

			$h .= \main\DesignUi::getTiles($tiles, ['touch', 'touch-large']);

		}

		return $h;

	}

	/* ------------------------------------------------------------------ côté collectif */

	/**
	 * Le titre de la liste côté collectif, sur le modèle de la liste des producteurs : le geste à
	 * droite du titre de l'écran. Le retour mène à la fiche du producteur dont les contrats sont les
	 * enfants, et la nomme en surtitre.
	 */
	public function getAmapListTitle(\structure\Structure $eStructure, Producer $eProducer, \Collection $cDistributionHeld, bool $create, int $level = 1): string {

		$button = '';

		if($create and $cDistributionHeld->notEmpty()) {
			$button = \main\DesignUi::getCreateButton(self::urlCreate($eStructure, $eProducer), s("Ouvrir un contrat"));
		}

		return \main\DesignUi::getPageHeader(
			s("Contrats"),
			back: ProducerUi::urlSheet($eProducer),
			create: $button,
			backLabel: encode($eProducer['producer']['name']),
			level: $level
		);

	}

	/**
	 * La page Contrats du bureau : les contrats en cours et à venir de chaque producteur, sous son
	 * nom, dans l'ordre des producteurs (`ProducerLib::getByAmap()`), et les terminés de tous, chacun
	 * avec son producteur, en tête dans leur tableau tant que l'un d'eux attend un geste, sinon dans
	 * la pile du bas (`getList()`). Un producteur sans contrat en cours ni à venir n'a pas de titre, et
	 * le nom de chacun passe un niveau sous « En cours et à venir » quand le tableau le pose.
	 * Chaque producteur porte ses contrats (`cContract`) et ses dates tenues à venir
	 * (`cDistributionHeld`), que la page a posées.
	 *
	 * @param array<int, array{subscribers: int, places: int}> $finishedPlaces
	 */
	public function getAmapList(\structure\Structure $eStructure, \Collection $cProducer, \Collection $cContractFinished, int $finishedOlder, bool $finishedAll, array $finishedPlaces): string {

		$awaiting = self::isFinishedAwaiting($cContractFinished);

		$h = '';

		foreach($cProducer as $eProducer) {

			if($eProducer['cContract']->empty()) {
				continue;
			}

			$h .= \main\DesignUi::getTitle(NULL, ProducerUi::getVignette($eProducer['producer'], $awaiting ? 'h3' : 'h2'), '<a href="'.ProducerUi::urlSheet($eProducer).'" class="btn btn-sm btn-outline-primary">'.s("Voir le producteur").'</a>', $h === '' ? '' : 'mt-3');

			foreach($eProducer['cContract'] as $eContract) {
				$h .= $this->getListRecord($eStructure, $eContract, $eProducer['cDistributionHeld'], Contract::AMAP, $awaiting ? 'h4' : 'h3');
			}

		}

		if($h === '' and $cContractFinished->empty() and $finishedOlder === 0) {
			return \main\DesignUi::getBlockEmpty(s("Aucun contrat"));
		}

		$url = \structure\StructureUi::urlAmapContracts($eStructure);

		if($awaiting) {

			$finished = $this->getListFinishedTable($eStructure, $cContractFinished, $finishedOlder, $finishedPlaces, $url, Contract::AMAP, TRUE, 'h2');

			return ($h === '') ? $finished : $finished.self::getListCurrentTitle('h2').$h;

		}

		if($h === '') {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucun contrat en cours ni à venir"));
		}

		$h .= $this->getListFinished($eStructure, $cContractFinished, $finishedOlder, $finishedAll, $finishedPlaces, $url, TRUE);

		return $h;

	}

	/**
	 * Le compteur des contrats qui vivent chez un producteur (`contractsCurrent`), sur son onglet
	 * Contrats et sur sa fiche vue du collectif. À zéro il reste vide : les deux côtés écrivent alors
	 * « Contrats » sans nombre.
	 */
	public static function getCurrentCounter(Producer $eProducer): string {

		return \main\DesignUi::getCounter($eProducer['contractsCurrent'] ?: '');

	}

	/**
	 * Le bloc Contrats de la fiche du producteur : sa page Contrats côté collectif, où mène son lien,
	 * avec au plus `SHEET_CONTRACTS` fiches (`getListRecords()`), et les mêmes terminés, en tableau
	 * au-dessus des fiches ou en pile dessous (`getList()`). Le tableau n'y prend pas de titre : sous
	 * « Contrats », ses groupes suffisent, et « En cours et à venir » vient un niveau sous le bloc.
	 * La page prépare les contrats (`cContract`) et les terminés comme la page Contrats
	 * (`ContractLib::splitByProducer()`), compte les contrats avant le plafond (`contractsShown`), pose le
	 * compteur de l'onglet Contrats du producteur (`contractsCurrent`), que le titre écrit par
	 * `getCurrentCounter()` pour que les deux côtés disent le même nombre, et le contrat qu'on
	 * ouvrirait (`eContractNew`). Le lien ne dit pas de nombre : le plafond porte sur les fiches, et la
	 * page où il mène les reprend toutes.
	 *
	 * Le titre et son geste s'écrivent avec ou sans contrat, comme ceux de
	 * `DistributionUi::getHeldBlock()` : le bloc vide ne fait que dire ce qui manque sous le titre.
	 */
	public function getSheetBlock(Producer $eProducer, \Collection $cDistributionHeld): string {

		$eStructure = $eProducer['amap'];
		$cContract = $eProducer['cContract'];
		$create = ($eProducer['eContractNew']->assertCreate() and $cDistributionHeld->notEmpty());

		$h = '<div id="'.self::getSheetBlockId($eProducer).'">';

			$h .= \main\DesignUi::getTitle('h3', s("Contrats").' '.self::getCurrentCounter($eProducer), $create ? '<a href="'.self::urlCreate($eStructure, $eProducer).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ouvrir un contrat").'</a>' : '', 'mt-2');

			if($cContract->empty() and $eProducer['cContractFinished']->empty() and $eProducer['finishedOlder'] === 0) {

				$h .= \main\DesignUi::getBlockEmpty(s("Aucun contrat pour ce producteur"));

			} else {

				$url = self::url($eStructure, $eProducer);
				$awaiting = self::isFinishedAwaiting($eProducer['cContractFinished']);

				if($awaiting) {

					$h .= $this->getListFinishedTable($eStructure, $eProducer['cContractFinished'], $eProducer['finishedOlder'], $eProducer['finishedPlaces'], $url, Contract::AMAP, FALSE, NULL);

					if($cContract->notEmpty()) {
						$h .= self::getListCurrentTitle('h4');
					}

				}

				if($awaiting === FALSE or $cContract->notEmpty()) {
					$h .= $this->getListRecords($eStructure, $cContract, $cDistributionHeld, Contract::AMAP, $awaiting ? 'h5' : 'h4');
				}

				if($eProducer['contractsShown'] > $cContract->count()) {
					$h .= '<div class="mb-2"><a href="'.$url.'">'.s("Voir les contrats").' '.\Asset::icon('chevron-right').'</a></div>';
				}

				if($awaiting === FALSE) {
					$h .= $this->getListFinished($eStructure, $eProducer['cContractFinished'], $eProducer['finishedOlder'], FALSE, $eProducer['finishedPlaces'], $url, FALSE);
				}

			}

		$h .= '</div>';

		return $h;

	}

	public static function getSheetBlockId(Producer $eProducer): string {
		return 'amap-producer-contracts-'.$eProducer['id'];
	}

	/* ------------------------------------------------------------------ le tunnel */

	/**
	 * L'en-tête des marches du tunnel, la même des deux côtés. Le retour garde l'adresse du fil qu'il
	 * remplace, le dernier cran avant « Ouvrir un contrat » : la page de l'AMAP pour la ferme, la
	 * fiche du producteur pour le collectif. La ferme nomme cette page en contexte, sous le disque de
	 * ses autres écrans, et la bande d'une AMAP en surtitre du retour. Un autre titre que « Ouvrir un
	 * contrat » vient de la vue, qui seule sait quelle marche elle rend.
	 *
	 * Sur une marche qui se tient sur le contrat écrit (`$eContract`), le titre porte l'état du
	 * brouillon : les marches ne relisent plus les réponses déjà données, et c'est ce badge qui dit
	 * qu'elles sont enregistrées.
	 */
	public static function getTunnelHeader(\structure\Structure $eStructure, Producer $eProducer, string $side, string $title = '', int $level = 1, Contract $eContract = new Contract(), bool $help = FALSE): string {

		$title = ($title === '') ? s("Ouvrir un contrat") : $title;
		$state = $eContract->empty() ? '' : self::getBadge(Contract::DRAFT);
		$tools = HelpUi::getButton('contract-tunnel', $help);

		return match($side) {
			Contract::PRODUCER => \main\DesignUi::getPageHeader($title, context: encode($eProducer['amap']['name']), state: $state, back: ListUi::urlAmap($eStructure, $eProducer), tools: $tools, level: $level),
			Contract::AMAP => \main\DesignUi::getPageHeader($title, state: $state, back: ProducerUi::urlSheet($eProducer), tools: $tools, backLabel: encode($eProducer['producer']['name']), level: $level)
		};

	}

	/**
	 * Les marches, dans l'ordre où elles se franchissent.
	 *
	 * Les deux premières précèdent l'écriture, les trois suivantes se tiennent sur le contrat
	 * lui-même : un contrat porte un nom non nul, donc rien ne s'écrit avant que la période ne soit
	 * saisie, et une marche qui n'a pas d'élément n'a rien où ranger ce qu'on lui donne.
	 *
	 * Le collectif ne franchit que les deux premières : les produits et la publication restent au
	 * producteur, et sa création le pose sur la fiche du brouillon.
	 *
	 * Une seule barre, avec ou sans date tenue : chaque marche garde son nom d'une marche à l'autre,
	 * et la deuxième reste « La période » même quand elle ne demande encore que le nom du brouillon.
	 */
	public static function getTunnelSteps(string $side): array {

		// La dernière marche nomme les options qu'elle règle avant la publication.
		$steps = match($side) {
			Contract::PRODUCER => [
				1 => s("Le type de contrat"),
				2 => s("La période"),
				3 => s("Ce que vous proposez"),
				4 => s("Le règlement"),
				5 => s("Options et publication")
			],
			Contract::AMAP => [
				1 => s("Le type de contrat"),
				2 => s("La période")
			]
		};

		if(Contract::hasProfileChoice() === FALSE) {
			unset($steps[1]);
		}

		return $steps;

	}

	/**
	 * Le cadre d'une marche, sur le parcours de démarrage du produit
	 * (`main/main/static/css/onboarding.css`), et non plus sur `util-steps`, qui dessine un
	 * cycle daté.
	 *
	 * ⚠️ `$questions` porte lui-même `onboarding-step is-current`. Le pied d'une marche tient le bas
	 * du panneau par un `margin-top: auto`, qui ne place rien tant que son parent n'est pas la
	 * colonne flexible du composant : le formulaire étant le seul enfant de la marche, c'est à lui
	 * de l'être, sans quoi le pied flotte au milieu du panneau.
	 *
	 * `$targets` porte l'adresse des marches déjà franchies qui se rouvrent, indexée par leur rang.
	 * On recule par les noms d'étapes, comme le composant le demande, et une marche sans adresse
	 * reste du texte : le type et la période d'un brouillon se rouvrent sur leurs propres adresses
	 * (`getTunnelProfileTarget()`, `getTunnelPeriodTarget()`), le nom d'un contrat n'a aucun écran
	 * d'édition une fois le contrat écrit.
	 *
	 * Aucune marche n'a d'aperçu dans la colonne de droite : `onboarding-panel-plain` la retire plutôt
	 * que de la laisser à moitié vide, et le conseil descend au bas des questions.
	 *
	 * Le panneau n'est pas une carte et la barre tient en tête de la colonne des questions, comme dans
	 * les autres parcours du dépôt : une marche ne pose qu'une question, et les réponses déjà données
	 * ne se relisent qu'à la dernière (décidé le 2026-11-23).
	 */
	public static function getTunnel(int $current, array $targets, string $skip, string $questions, string $tip, string $side): string {

		\Asset::css('main', 'onboarding.css');

		$h = '<div class="onboarding">';

			// Sans phrase d'en-tête : les marches disent déjà ce qui se choisit. Annuler y reste seul, à
			// droite, et `onboarding-bound` le pose sur le bord droit du panneau plutôt que sur celui de la
			// page. `text-sm` donne au bloc la hauteur de ligne du lien, sans quoi le panneau descend.
			$h .= '<div class="onboarding-bound text-end text-sm">';
				$h .= $skip;
			$h .= '</div>';

			$h .= '<div class="onboarding-panel onboarding-panel-plain">';

				$h .= '<div class="onboarding-steps">';

					$h .= self::getTunnelProgress(self::getTunnelSteps($side), $current, $targets);

					$h .= $questions;

					$h .= self::getTunnelTip($tip);

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La barre d'un parcours de l'AMAP, celle de la création du contrat comme celle de l'inscription
	 * d'un adhérent (`SubscriptionUi::getSubscribeForm()`) : `$steps` nomme les marches, indexées par
	 * leur rang.
	 *
	 * Deux façons d'avancer. Quand chaque marche est une adresse, le serveur pose l'état de la barre
	 * et `$targets` donne l'adresse des marches qui se rouvrent. Quand toutes les marches tiennent dans
	 * un seul formulaire (`$scripted`), c'est `MainOnboarding` qui avance : chaque segment porte son
	 * rang en `data-step`, que le composant remplit par position, et chaque nom le sien en
	 * `data-onboarding-name`, par lequel on recule.
	 *
	 * `$fixed` nomme, avant les autres, les marches que le formulaire a répondues d'office sans rien
	 * laisser changer : elles n'ont pas de rang, leur segment reste plein quelle que soit la marche
	 * ouverte, et leur nom ne ramène nulle part. Sans `data-step` ni `data-onboarding-name`,
	 * `MainOnboarding` n'y touche pas.
	 *
	 * Une marche seule n'a ni barre ni nom : il n'y a pas de parcours à situer, et son nom redirait la
	 * question posée juste dessous.
	 */
	public static function getTunnelProgress(array $steps, int $current, array $targets = [], bool $scripted = FALSE, array $fixed = []): string {

		if(count($fixed) + count($steps) <= 1) {
			return '';
		}

		$h = '<div class="onboarding-progress">';

			$h .= '<div class="onboarding-stepper">';

				foreach($fixed as $name) {
					$h .= '<span class="is-done"></span>';
				}

				foreach($steps as $step => $name) {

					$position = $scripted ? ' data-step="'.$step.'"' : '';

					if($step < $current) {
						$h .= '<span class="is-done"'.$position.'></span>';
					} else if($step === $current) {
						$h .= '<span class="is-current"'.$position.'></span>';
					} else {
						$h .= '<span'.$position.'></span>';
					}

				}

			$h .= '</div>';

			$h .= '<div class="onboarding-progress-label onboarding-progress-names">';

				foreach($fixed as $name) {
					$h .= '<span>'.$name.'</span>';
				}

				foreach($steps as $step => $name) {

					if($scripted) {
						$h .= '<span'.(($step === $current) ? ' class="is-current"' : '').' data-onboarding-name="'.$step.'">'.$name.'</span>';
					} else if($step === $current) {
						$h .= '<span class="is-current">'.$name.'</span>';
					} else if(array_key_exists($step, $targets)) {
						$h .= '<a href="'.$targets[$step].'" class="is-done">'.$name.'</a>';
					} else {
						$h .= '<span>'.$name.'</span>';
					}

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une marche sans conseil n'en affiche pas la carte : le pied resterait sinon occupé par un cadre
	 * et une icône qui ne disent rien.
	 */
	protected static function getTunnelTip(string $tip): string {

		if($tip === '') {
			return '';
		}

		return '<div class="util-card onboarding-tip">'.\Asset::icon('info-circle').'<div>'.$tip.'</div></div>';

	}

	/**
	 * La sortie du parcours, dans le coin que le composant lui réserve. Avant l'écriture elle annule,
	 * après elle laisse le contrat où il en est : « Laisser » et non « Enregistrer », le contrat
	 * étant écrit depuis la deuxième marche et un bouton qui prétendrait l'enregistrer promettrait un
	 * geste qui n'a pas lieu.
	 */
	public static function getTunnelSkip(string $url, string $label): string {
		return '<a href="'.$url.'" class="onboarding-header-skip">'.$label.'</a>';
	}

	public static function getTunnelFooter(string $action): string {
		return '<div class="onboarding-footer"><div class="onboarding-footer-main">'.$action.'</div></div>';
	}


	public function getCreateProfile(\structure\Structure $eStructureProducer, Producer $eProducer, ?string $profile, string $side): string {

		$form = new \util\FormUi();

		$h = $form->open('amap-contract-profile', [
			'action' => self::urlCreate($eStructureProducer, $eProducer),
			'method' => 'get',
			'class' => 'onboarding-step is-current'
		]);

			$h .= $this->getProfileField($form, $profile ?? Contract::SEASON_BASKET, $side);

			$h .= self::getTunnelFooter($form->submit(s("Continuer").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary']));

		$h .= $form->close();

		return self::getTunnel(
			1,
			[],
			self::getTunnelSkip(self::url($eStructureProducer, $eProducer), s("Annuler")),
			$h,
			'',
			$side
		);

	}

	/**
	 * La question de la marche « Le type de contrat » et ses réponses, à la création comme sur un
	 * brouillon. `$confirm` se pose sur le bouton de chaque type autre que `$profile` : le clic
	 * délégué de `data-confirm` (`lime.js`) annule le clic refusé, et le navigateur rend alors au
	 * bouton d'origine son état coché.
	 */
	protected function getProfileField(\util\FormUi $form, string $profile, string $side, ?string $confirm = NULL): string {

		// La question part de la finalité, qui choisit ce que reçoit l'adhérent, et non du type de
		// contrat qui en découle (décidé le 2026-11-20).
		$h = '<h2>'.s("Qui choisit ce que reçoit l'adhérent ?").'</h2>';

		// Chaque option porte sa clé pour libellé : `callbackRadioContent` ne reçoit que le libellé,
		// et c'est la clé qui désigne le profil dont on veut la tuile.
		$profiles = Contract::getProfilesCreate();

		// `required` évite l'option « Aucun » que `radios()` ajoute d'office : un contrat part
		// toujours d'un profil.
		$h .= '<div class="onboarding-tiles">';
			$h .= $form->radios('profile', array_combine($profiles, $profiles), $profile, [
				'required' => TRUE,
				'callbackRadioContent' => fn(string $value) => \main\DesignUi::getOnboardingTile(self::getProfileTitle($value, $side), self::getProfileLead($value, $side)),
				'callbackRadioAttributes' => fn($option, $key) => ($confirm !== NULL and $key !== $profile) ? ['data-confirm' => $confirm] : []
			]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La marche « Le type de contrat » d'un brouillon, sur le contrat écrit, comme `getUpdatePeriod()`
	 * l'est de la marche 2. Changer de type remet aux valeurs de départ les réglages du type quitté et
	 * coupe une copie de son original (`ContractLib::updateProfile()`) : la confirmation le dit avant
	 * le geste quand un réglage saisi se perd (`profileSettings`, que la page pose par
	 * `ContractLib::hasProfileSettings()`), et toujours sur une copie (décidé le 2026-11-23).
	 */
	public function getUpdateProfile(\structure\Structure $eStructureProducer, Contract $eContract): string {

		$eContract->expects(['profile', 'profileSettings', 'duplicatedFrom']);

		$copy = $eContract['duplicatedFrom']->notEmpty();

		if($eContract['profileSettings'] or $copy) {
			$confirm = s("Changer le type de ce contrat ? Les paramètres propres à son type actuel reprendront leurs valeurs de départ. Ses produits restent.");
			$confirm .= $copy ? ' '.s("Les adhérents du contrat précédent ne recevront pas d'invitation à le reprendre.") : '';
		} else {
			$confirm = NULL;
		}

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/contract:doUpdateProfile', [
			'class' => 'onboarding-step is-current'
		]);

			$h .= $form->hidden('id', $eContract);

			$h .= $this->getProfileField($form, $eContract['profile'], Contract::PRODUCER, $confirm);

			$h .= self::getTunnelFooter($form->submit(s("Continuer").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary']));

		$h .= $form->close();

		return self::getTunnel(
			1,
			self::getTunnelPeriodTarget($eStructureProducer, $eContract) + [
				3 => self::urlContract($eStructureProducer, $eContract, 'produits'),
				4 => self::urlPayment($eStructureProducer, $eContract),
				5 => self::urlPublish($eStructureProducer, $eContract)
			],
			self::getTunnelSkip(self::urlContract($eStructureProducer, $eContract), s("Laisser en brouillon")),
			$h,
			'',
			Contract::PRODUCER
		);

	}

	/**
	 * La seconde marche, celle qui écrit : le nom et la période, rien d'autre. La clôture des
	 * souscriptions et les places se règlent à la relecture, dans « Souscriptions », ou dans l'onglet
	 * Paramètres, sur leurs valeurs de départ (décidé le 2026-11-23).
	 *
	 * Le conseil ne parle qu'à un contrat de livraisons régulières, qui sert toutes les distributions
	 * de sa période : un produit livré moins souvent va dans un contrat en commande par date, que le
	 * conseil ne nomme que s'il peut se choisir à la première marche (`Contract::hasProfileChoice()`).
	 *
	 * Les deux bornes se lisent au-dessus de leur champ, côte à côte : `columns` à 1 retire au
	 * formulaire le partage libellé/champ que `FormUi::open()` lui pose d'office.
	 */
	public function getCreatePeriod(\structure\Structure $eStructureProducer, Producer $eProducer, Contract $eContract, array $calendar, string $side): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax('/amap/contract:doCreate', [
			'class' => 'onboarding-step is-current',
			'data-calendar-url' => self::urlCreate($eStructureProducer, $eProducer).'/calendrier'
		]);

			// La marche ne s'ouvre que sur des dates tenues (`$readTunnel`) : la période s'y choisit toujours.
			$h .= '<h2>'.s("Sur quelle période ?").'</h2>';

			$h .= $form->hidden('producer', $eProducer);
			$h .= $form->hidden('profile', $eContract['profile']);

			if($side === Contract::AMAP) {
				$h .= $form->hidden('origin', 'amap');
			}

			$h .= $form->dynamicGroups($eContract, ['name']);
			$h .= '<div class="util-fields">'.$form->dynamicGroups($eContract, ['startAt', 'endAt']).'</div>';

			$h .= $this->getTunnelHeld($calendar, $side);

			$h .= self::getTunnelFooter(match($side) {
				Contract::PRODUCER => $form->submit(s("Continuer").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary']),
				Contract::AMAP => $form->submit(s("Créer le contrat"), ['class' => 'btn btn-primary'])
			});

		$h .= $form->close();

		return self::getTunnel(
			2,
			Contract::hasProfileChoice() ? [1 => self::urlCreateProfile($eStructureProducer, $eProducer, $eContract['profile'])] : [],
			self::getTunnelSkip(self::url($eStructureProducer, $eProducer), s("Annuler")),
			$h,
			($eContract['profile'] === Contract::SEASON_BASKET and Contract::hasProfileChoice())
				? s("Pour un produit livré moins souvent, un contrat en commande par date laisse l'adhérent choisir les distributions où il le reçoit.")
				: '',
			$side
		);

	}

	/**
	 * La marche « La période » d'un brouillon ouvert sans date tenue, une fois les dates posées : les
	 * deux bornes et le calendrier de la marche 2, sur le contrat écrit. Elle ne s'ouvre qu'une fois
	 * (`Contract::acceptUpdatePeriod()`) et mène à « Options et publication ».
	 *
	 * Un contrat réglé autrement que par cagnotte y pose aussi ses échéances, sous le calendrier :
	 * elles se situent dans la période, et la marche « Le règlement » est passée sans elle
	 * (`Contract::asksPaymentDates()`). `$properties` et `$propertiesDates` sont les deux listes que
	 * l'action construit, l'une après l'autre (`ContractLib::getPropertiesPeriod()`,
	 * `ContractLib::getPropertiesPaymentDates()`).
	 */
	public function getUpdatePeriod(\structure\Structure $eStructureProducer, Contract $eContract, array $calendar, array $properties, array $propertiesDates): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax('/amap/contract:doUpdatePeriod', [
			'class' => 'onboarding-step is-current',
			'data-calendar-url' => self::urlCreate($eStructureProducer, $eContract['producer']).'/calendrier'
		]);

			$h .= '<h2>'.s("Sur quelle période ?").'</h2>';

			$h .= $form->hidden('id', $eContract);

			$h .= '<div class="util-fields">'.$form->dynamicGroups($eContract, $properties).'</div>';

			$h .= $this->getTunnelHeld($calendar, Contract::PRODUCER);

			if($propertiesDates !== []) {

				\Asset::js('amap', 'contractPayment.js');
				\Asset::css('amap', 'contract.css');

				$h .= $form->dynamicGroups($eContract, $propertiesDates);

			}

			$h .= self::getTunnelFooter($form->submit(s("Continuer").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary']));

		$h .= $form->close();

		return self::getTunnel(
			2,
			self::getTunnelProfileTarget($eStructureProducer, $eContract) + [
				3 => self::urlContract($eStructureProducer, $eContract, 'produits'),
				4 => self::urlPayment($eStructureProducer, $eContract),
				5 => self::urlPublish($eStructureProducer, $eContract)
			],
			self::getTunnelSkip(self::urlContract($eStructureProducer, $eContract), s("Laisser en brouillon")),
			$h,
			'',
			Contract::PRODUCER
		);

	}

	/**
	 * Les dates du contrat, sous la période de la marche 2, dans la forme du groupe « Rythme » de
	 * « Choisir les dates » (`DistributionUi::updateHolder()`) : le rythme, puis une case par date que
	 * le producteur tient dans la période, sous le compte des dates choisies sur ce total. Le calendrier
	 * se rejoue seul quand une borne ou le rythme change (`AmapContract.refreshCalendar()`), sans que
	 * rien ne soit écrit.
	 */
	protected function getTunnelHeld(array $calendar, string $side): string {

		\Asset::js('amap', 'distribution.js');

		// Le libellé au-dessus du champ, comme les autres groupes de la marche (`getCreatePeriod()`).
		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->dynamicField(new Producer(['datesFrequency' => $calendar['frequency']]), 'datesFrequency');
		$h .= '<div data-wrapper="distributions">';
			$h .= $this->getTunnelCalendar($calendar, $side);
		$h .= '</div>';

		return $form->group(s("Rythme"), $h, ['data-wrapper' => 'datesFrequency']);

	}

	public static function urlPeriod(\structure\Structure $eStructure, Contract $eContract): string {
		return self::urlContract($eStructure, $eContract, 'periode');
	}

	public static function urlUpdateProfile(\structure\Structure $eStructure, Contract $eContract): string {
		return self::urlContract($eStructure, $eContract, 'type');
	}

	/**
	 * La quatrième marche, « Le règlement » : le mode et ce qu'il demande. `$properties` est la liste
	 * que la page rend (`ContractLib::getPropertiesPayment()`).
	 *
	 * Les échéances s'y demandent comme sur l'onglet Paramètres, sous l'échéancier et sur facture, que
	 * `contractPayment.js` relit à chaque changement de mode. `doUpdatePayment` ne les construit que
	 * sous ces modes (`ContractLib::getPropertiesPaymentDates()`) : masqué, le champ se poste sans
	 * être jugé ni écrit.
	 */
	public function getTunnelPayment(\structure\Structure $eStructureProducer, Contract $eContract, array $properties): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/contract:doUpdatePayment', self::getPaymentFormAttributes($eContract, 'onboarding-step is-current'));

			$h .= '<h2>'.s("Comment vos adhérents vous règlent-ils ?").'</h2>';

			$h .= $form->hidden('id', $eContract);

			$h .= self::getPaymentModes($form, $eContract, $properties);

			$h .= self::getTunnelFooter($form->submit(s("Continuer").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary']));

		$h .= $form->close();

		return self::getTunnel(
			4,
			self::getTunnelProfileTarget($eStructureProducer, $eContract) + self::getTunnelPeriodTarget($eStructureProducer, $eContract) + [3 => self::urlContract($eStructureProducer, $eContract, 'produits')],
			self::getTunnelSkip(self::urlContract($eStructureProducer, $eContract), s("Laisser en brouillon")),
			$h,
			'',
			Contract::PRODUCER
		);

	}

	/**
	 * La dernière marche : les règles du contrat, celles qui se contredisent en tête, puis le geste
	 * qui publie.
	 *
	 * Le nom du contrat reste le titre : il est le sujet de l'écran, et la tête de page dit « Ouvrir
	 * un contrat » sans le nommer.
	 *
	 * Toutes les règles sont relues, y compris celles qui ne se règlent que dans l'onglet Paramètres,
	 * avec leur valeur de départ : le producteur publie ce qu'il n'a parfois jamais ouvert. Chacune se
	 * change dans son panneau, qui recharge la marche derrière lui.
	 *
	 * L'écran n'existe que sur un brouillon, et c'est la page qui le tient : un contrat publié n'a
	 * plus rien à relire avant de l'être, et la barre des marches ne le suit pas au-delà.
	 */
	public function getPublish(\structure\Structure $eStructureProducer, Contract $eContract, bool $help = FALSE): string {

		$h = '<div class="onboarding-step is-current">';

			$h .= '<h2>'.encode($eContract['name']).' '.self::getBadge(Contract::DRAFT).'</h2>';

			// La marche dit ce qui manque à la place d'un geste que `ContractLib::publish()` refuserait,
			// dans l'ordre de `Contract::getPublishRefusals()` : elle ramène là où cela s'ajoute quand
			// le producteur peut l'ajouter d'ici.
			$refusals = $eContract->getPublishRefusals();

			// Le producteur qui ne fait plus partie de l'AMAP vient seul dans la liste : son brouillon se
			// relit encore, et la phrase prend la place du geste qu'aucun ajout ne rendrait.
			if($refusals === [Contract::PUBLISH_REFUSED_PRODUCER]) {

				$h .= $this->getRules($eStructureProducer, $eContract, $refusals);
				$h .= \util\FormUi::info(self::getPublishRefusal($eContract, Contract::PUBLISH_REFUSED_PRODUCER));

			} else if(in_array(Contract::PUBLISH_REFUSED_PRODUCTS, $refusals, TRUE)) {

				[$title, $text] = match($eContract['profile']) {
					Contract::SEASON_BASKET => [s("Ce contrat ne propose aucun produit"), s("Un adhérent souscrit à un produit du contrat, il en faut donc au moins un pour le publier.")],
					Contract::ORDER_BY_DATE => [s("Ce contrat ne propose aucun produit"), s("Un adhérent souscrit à un produit du contrat, il en faut donc au moins un pour le publier.")]
				};

				// Le geste d'ajout est au pied du tunnel, juste dessous : le bloc dit le vide sans le répéter
				$h .= \main\DesignUi::getBlockEmpty($title, $text);

				$label = match($eContract['profile']) {
					Contract::SEASON_BASKET => s("Ajouter un produit au contrat"),
					Contract::ORDER_BY_DATE => s("Ajouter un produit au contrat")
				};

				$h .= self::getTunnelFooter('<a href="'.self::urlContract($eStructureProducer, $eContract, 'produits').'" class="btn btn-primary">'.$label.'</a>');

			} else if(in_array(Contract::PUBLISH_REFUSED_PERIOD, $refusals, TRUE)) {

				// La publication exige la période (`Contract::acceptPublish()`) : la marche relit les
				// règles, et dit ce qui reste à la place du geste qui publie.
				$h .= $this->getRules($eStructureProducer, $eContract, $refusals);

				if($eContract->acceptUpdatePeriod()) {
					$h .= self::getTunnelFooter('<a href="'.self::urlPeriod($eStructureProducer, $eContract).'" class="btn btn-primary">'.s("Choisir la période").' '.\Asset::icon('arrow-right').'</a>');
				} else {
					$h .= self::getPeriodAwaitingDates($eContract['producer']);
				}

			} else {

				$h .= $this->getConflicts($eContract);

				if($refusals !== []) {
					$h .= self::getPublishRefusalBlock($eContract, $refusals[0], Contract::PRODUCER);
				}

				$h .= $this->getRules($eStructureProducer, $eContract, $refusals);

				if($refusals === []) {
					$h .= self::getTunnelFooter('<div class="amap-contract-publish"><a data-ajax="/amap/contract:doPublish" post-id="'.$eContract['id'].'" post-origin="tunnel" data-confirm="'.self::getPublishConfirm($eContract).'" class="btn btn-primary amap-contract-publish-action">'.s("Publier le contrat").'</a>'.HelpUi::getButton('contract-publish', $help).'</div>');
				}

			}

		$h .= '</div>';

		return self::getTunnel(
			5,
			self::getTunnelProfileTarget($eStructureProducer, $eContract) + self::getTunnelPeriodTarget($eStructureProducer, $eContract) + [
				3 => self::urlContract($eStructureProducer, $eContract, 'produits'),
				4 => self::urlPayment($eStructureProducer, $eContract)
			],
			self::getTunnelSkip(self::urlContract($eStructureProducer, $eContract), s("Laisser en brouillon")),
			$h,
			'<b>'.s("Une fois le contrat publié, vous ne pourrez plus le supprimer.").'</b> '.s("Vous pourrez l'archiver, et les souscriptions des adhérents resteront."),
			Contract::PRODUCER
		);

	}

	/**
	 * La période d'un brouillon dont le producteur ne tient encore aucune date : elle se choisit parmi
	 * les distributions qu'il livre, et le bloc mène au panneau où il les choisit, qui recharge la
	 * marche (`origin=tunnel`). Sans le droit de les choisir, le bloc ne dit que ce qui manque.
	 */
	public static function getPeriodAwaitingDates(Producer $eProducer): string {

		if($eProducer->assertUpdateDates() === FALSE) {
			return \main\DesignUi::getBlockEmpty(s("La période attend vos dates"), s("Votre contrat porte sur les distributions que vous livrez, et vous n'en livrez aucune."));
		}

		$text = s("Votre contrat porte sur les distributions que vous livrez. Choisissez-les parmi celles de l'AMAP, puis la période du contrat.");

		$button = '<a href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin=tunnel" class="btn btn-primary">'.\Asset::icon('calendar-check').' '.s("Choisir mes dates").'</a>';

		return \main\DesignUi::getBlockEmpty(s("La période attend vos dates"), $text, $button, cta: TRUE);

	}

	/**
	 * Ce que la confirmation dit avant de publier : que le geste ne se défait pas, et qui pourra
	 * souscrire. La même phrase sur la marche et sur la tête de la fiche, qui publient l'une et
	 * l'autre.
	 */
	protected static function getPublishConfirm(Contract $eContract): string {
		return s("Les adhérents de {value} pourront souscrire à ce contrat dès maintenant, et vous ne pourrez plus le supprimer.", encode($eContract['producer']['amap']['name']));
	}

	/**
	 * Pourquoi le contrat ne se publie pas encore, pour l'un des refus de
	 * `Contract::getPublishRefusals()`. C'est la seule source de ces phrases : l'écran les met à la
	 * place du bouton, et `AlertUi` les reprend pour le refus de `ContractLib::publish()`.
	 *
	 * Le producteur est nommé et non désigné par « votre structure » : le bureau publie aussi, et ne
	 * livre rien.
	 *
	 * Sous la fiche des conditions (`getTerms()`), qui vient de dire la période, `$period` à FALSE
	 * évite de la redire.
	 */
	public static function getPublishRefusal(Contract $eContract, string $refusal, bool $period = TRUE): string {

		$producer = encode($eContract['producer']['producer']['name']);

		return match($refusal) {
			Contract::PUBLISH_REFUSED_PRODUCER => s("Ce producteur ne fait plus partie de l'AMAP, ce brouillon ne peut plus être publié."),
			Contract::PUBLISH_REFUSED_PRODUCTS => match($eContract['profile']) {
				Contract::SEASON_BASKET => s("Ce contrat ne propose aucun produit. Ajoutez au moins un produit avant de le publier."),
				Contract::ORDER_BY_DATE => s("Ce contrat ne propose aucun produit. Ajoutez au moins une ligne avant de le publier.")
			},
			Contract::PUBLISH_REFUSED_VAT => p("La TVA d'un produit de ce contrat n'est pas paramétrée. Paramétrez-la avant de le publier.", "La TVA de {value} produits de ce contrat n'est pas paramétrée. Paramétrez-la avant de le publier.", $eContract->getProductsVatRateMissing()->count()),
			Contract::PUBLISH_REFUSED_NEGATIVE => self::getTotalNegativeRefusal($eContract),
			Contract::PUBLISH_REFUSED_PERIOD => s("Ce contrat n'a pas encore de période. Il faut la choisir parmi les distributions que {producer} livre avant de le publier.", ['producer' => $producer]),
			Contract::PUBLISH_REFUSED_DISTRIBUTIONS => ($period
				? s("{producer} ne livre aucune distribution {period}.", ['producer' => $producer, 'period' => self::getPeriod($eContract)])
				: s("{producer} ne livre aucune distribution sur cette période.", ['producer' => $producer])
			).' '.s("Vous pourrez le publier dès qu'il aura des dates sur cette période."),
			Contract::PUBLISH_REFUSED_PAYMENT_METHODS => s("Ce contrat ne propose aucun moyen de règlement. Choisissez-en au moins un dans ses paramètres avant de le publier.")
		};

	}

	/**
	 * Le total d'une distribution sous zéro (`Contract::getProductsTotalNegative()`). Un seul produit
	 * de saison se nomme avec le total qu'il donnerait, celui d'une part, comme l'adhérent le lirait ;
	 * plusieurs se nomment sans montant, chacun ayant le sien.
	 */
	protected static function getTotalNegativeRefusal(Contract $eContract): string {

		$cContractProduct = $eContract->getProductsTotalNegative();

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			return s("Aucun produit de ce contrat n'a un prix positif, et le total d'une date passerait toujours sous zéro. Ajoutez un produit à prix positif avant de publier le contrat.");
		}

		if($cContractProduct->count() === 1) {

			$eContractProduct = $cContractProduct->first();

			return s("Un adhérent souscrit à un seul produit, et avec {product} le total d'une distribution serait de {amount}. Retirez ce produit ou donnez-lui un prix positif avant de publier le contrat.", [
				'product' => encode($eContractProduct['product']['name']),
				'amount' => \util\TextUi::money($eContractProduct['pricePartShown'])
			]);

		} else {

			return s("Un adhérent souscrit à un seul produit, et avec {products} le total d'une distribution passerait sous zéro. Retirez ces produits ou donnez-leur un prix positif avant de publier le contrat.", [
				'products' => implode(', ', $cContractProduct->makeArray(fn(ContractProduct $eContractProduct) => encode($eContractProduct['product']['name'])))
			]);

		}

	}

	/**
	 * Le refus à la place du bouton. util-block-empty quand il constate ce qui manque, util-block-cta
	 * quand il porte le geste qui le lève, comme le bloc des distributions tenues (`getHeldEmpty()`).
	 */
	protected static function getPublishRefusalBlock(Contract $eContract, string $refusal, string $side): string {

		$held = self::hasPublishRefusalHeld($eContract, $refusal);

		$buttons = $held ? self::getPublishRefusalButton($eContract, $refusal, $side) : '';

		return \main\DesignUi::getBlockEmpty(s("Vous ne pouvez pas encore publier ce contrat"), self::getPublishRefusal($eContract, $refusal), $buttons, cta: $held);

	}

	/**
	 * Le refus « aucune distribution » se lève dans le panneau des dates du producteur, et le lecteur
	 * n'y est mené que s'il peut les choisir (`Producer::canUpdateDates()`). Le refus de TVA se lève
	 * sur la fiche du produit, gardée par la gestion de la structure productrice. Les autres refus se
	 * lèvent dans le contrat lui-même, ou pas du tout.
	 */
	protected static function hasPublishRefusalHeld(Contract $eContract, string $refusal): bool {

		return match($refusal) {
			Contract::PUBLISH_REFUSED_DISTRIBUTIONS => $eContract['producer']->assertUpdateDates(),
			Contract::PUBLISH_REFUSED_VAT => $eContract['producer']['producer']->canManage(),
			default => FALSE
		};

	}

	/**
	 * Le geste qui lève un refus, quand `hasPublishRefusalHeld()` dit que le lecteur peut le faire.
	 */
	protected static function getPublishRefusalButton(Contract $eContract, string $refusal, string $side): string {

		return match($refusal) {
			Contract::PUBLISH_REFUSED_DISTRIBUTIONS => self::getHeldButton($eContract['producer'], $side),
			Contract::PUBLISH_REFUSED_VAT => self::getVatRateMissingButton($eContract)
		};

	}

	/**
	 * Le taux se règle sur la fiche du produit, que seul gère qui gère la structure productrice
	 * (`Product::canWrite()`) : le bureau de l'AMAP lit le refus sans le geste.
	 */
	protected static function getVatRateMissingButton(Contract $eContract): string {

		$cContractProduct = $eContract->getProductsVatRateMissing();

		return '<a href="'.\product\ProductUi::url($cContractProduct->first()['product']).'" class="btn btn-primary">'.p("Paramétrer sa TVA", "Paramétrer leur TVA", $cContractProduct->count()).'</a>';

	}

	/**
	 * La marche « Le type de contrat » se rouvre sur un brouillon, quand plus d'un type se crée.
	 * Publique, comme `getTunnelPeriodTarget()` : la marche 3 se rend dans `ContractProductUi`.
	 */
	public static function getTunnelProfileTarget(\structure\Structure $eStructureProducer, Contract $eContract): array {
		return (Contract::hasProfileChoice() and $eContract->assertUpdateProfile()) ? [1 => self::urlUpdateProfile($eStructureProducer, $eContract)] : [];
	}

	/**
	 * La marche « La période » se rouvre sur un brouillon dès que le producteur tient une date, qu'il
	 * ait déjà sa période ou non (`Contract::acceptUpdatePeriod()`).
	 */
	public static function getTunnelPeriodTarget(\structure\Structure $eStructureProducer, Contract $eContract): array {
		return $eContract->acceptUpdatePeriod() ? [2 => self::urlPeriod($eStructureProducer, $eContract)] : [];
	}

	public static function urlUpdateRule(Contract $eContract, string $rule): string {
		return '/amap/contract:updateRule?id='.$eContract['id'].'&rule='.$rule;
	}

	/**
	 * Les règles en lecture, une rangée par règle, comme les conditions de la fiche publiée
	 * (`getTerms()`) : le premier terme de la règle en valeur, les suivants dessous. Chaque rangée
	 * qui se change s'ouvre entière sur son panneau. La période n'en a pas : ses bornes se changent
	 * sur la marche « La période », que la barre rouvre (`getTunnelPeriodTarget()`), et son nom n'a
	 * pas d'écran d'édition une fois le contrat écrit. Les formules se changent sur la marche qui les
	 * compose, et non dans un panneau. `$refusals` sont les refus de publication que la marche a lus
	 * (`Contract::getPublishRefusals()`) : la rangée que l'un d'eux nomme dit ce qui la bloque.
	 *
	 * Sans util-record-item-wide, que la fiche publiée donne à ses rangées : au téléphone, il rend au
	 * libellé d'une rangée qui s'ouvre sa largeur propre, et la colonne des valeurs se décalerait
	 * d'une rangée à l'autre.
	 */
	protected function getRules(\structure\Structure $eStructureProducer, Contract $eContract, array $refusals): string {

		$change = fn(string $url, string $icon = 'pencil') => '<a href="'.$url.'">'.\Asset::icon($icon).'</a>';

		$rule = function(string $label, array $terms, string $action = '', string $class = ''): string {

			$value = mb_ucfirst(array_shift($terms));

			if($terms !== []) {
				$value .= '<div class="util-annotation">'.implode(', ', $terms).'</div>';
			}

			return \main\DesignUi::getRecordItem($label, $value, $action, trim($class.($action === '' ? '' : ' util-record-item-open')));

		};

		$items = [];

		$items[] = $rule(s("Période"), $eContract->hasPeriod() ? self::getTermsDistributionsTerms($eContract['cDistribution']) : ['<span class="color-muted">'.s("À choisir").'</span>']);

		$changeProducts = $change(self::urlContract($eStructureProducer, $eContract, 'produits'), 'chevron-right');

		// Sans produit, la marche ne relit les règles que si un refus passe avant celui des produits
		// (`Contract::getPublishRefusals()`) : la rangée reste, vide comme la période, avec son chevron.
		if($eContract['cContractProduct']->empty()) {
			$items[] = $rule(s("Produits"), ['<span class="color-muted">'.s("À choisir").'</span>'], $changeProducts);
		} else {
			$items[] = $this->getTermsProductsItem($eContract, $changeProducts, 'util-record-item-open', price: TRUE);
		}

		// Ce que l'adhérent lira sur la carte du contrat à rejoindre, à la place de la liste des produits.
		// Elle s'écrit sur la marche des produits, où mène son chevron.
		if($eContract['description'] !== NULL) {
			$items[] = \main\DesignUi::getRecordItem(s("Description"), encode($eContract['description']), $changeProducts, 'util-record-item-open');
		}

		// Ce que la publication pose dans la boutique de l'AMAP (`ContractLib::getShopCatalogs()`), sans
		// geste : le catalogue d'une ligne se change avec elle, sur la marche des produits.
		if($eContract['cCatalogShop']->notEmpty()) {
			$items[] = \main\DesignUi::getRecordItem(s("Boutique de l'AMAP"), implode('<br/>', $eContract['cCatalogShop']->makeArray(fn(\catalog\Catalog $eCatalog) => s("Catalogue {value}", ContractProductUi::getCatalogLink($eContract, $eCatalog)))));
		}

		$changePayment = $eContract->assertUpdatePayment() ? $change(self::urlUpdateRule($eContract, ContractLib::RULE_PAYMENT)) : '';

		$payment = self::getRulePaymentTerms($eContract);
		$paymentClass = '';

		// La rangée que la publication attend porte en valeur ce qui la bloque, les autres termes dessous.
		if(isset($payment['missing'])) {

			if(in_array(Contract::PUBLISH_REFUSED_PAYMENT_METHODS, $refusals, TRUE)) {
				$payment = ['missing' => $payment['missing']] + $payment;
				$paymentClass = 'util-record-item-todo';
			} else {
				$payment['missing'] = '<span class="util-empty">'.$payment['missing'].'</span>';
			}

		}

		$items[] = $rule(s("Règlement"), $payment, $changePayment, $paymentClass);

		// Les échéances ont leur rangée : dans celle du règlement, leurs dates se liraient comme la
		// suite de ses termes, eux aussi séparés par des virgules. Elles détaillent le règlement, et
		// passent entières dessous, sans valeur. Leur crayon ouvre le panneau du règlement, qui porte
		// leur champ.
		if($eContract->asksPaymentDates() and $eContract['paymentDates'] !== NULL) {
			$items[] = $rule(self::getPaymentDatesLabel($eContract), ['', self::getRulePaymentDates($eContract)], $changePayment);
		}

		$items[] = $rule(s("Engagement"), [$this->getRuleEngagement($eContract)], $change(self::urlUpdateRule($eContract, ContractLib::RULE_ENGAGEMENT)));

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			$items[] = $rule(s("Commandes"), self::getOrderDeadlineTerms($eContract), $change(self::urlUpdateRule($eContract, ContractLib::RULE_ORDERS)));
		}

		if($eContract['profile'] === Contract::SEASON_BASKET) {
			$items[] = $rule(s("Absences"), $this->getRuleAbsences($eContract), $change(self::urlUpdateRule($eContract, ContractLib::RULE_ABSENCES)));
		}

		$items[] = $rule(s("Souscriptions"), $this->getRuleSubscriptions($eContract), $change(self::urlUpdateRule($eContract, ContractLib::RULE_SUBSCRIPTIONS)));

		if($eContract['profile'] === Contract::SEASON_BASKET) {
			$items[] = $rule(s("Changement de produit"), $this->getRuleChange($eContract), $change(self::urlUpdateRule($eContract, ContractLib::RULE_CHANGE)));
		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.implode('', $items).'</ul>', 'plain');

	}

	/**
	 * Le règlement du contrat en une phrase, aux mêmes mots sur sa fiche et à la marche « La signature »
	 * d'une inscription (`SubscriptionUi::getSubscribeRule()`).
	 *
	 * `$counts` porte les nombres de règlements que la phrase dit : `NULL` pour ceux du contrat, aucun
	 * quand les cartes du choix les portent juste au-dessus (`SubscriptionUi::getPaymentCountChoices()`),
	 * ou le nombre réel d'échéances de la seule carte que le minimum par échéance laisse. Sans
	 * `$missing`, elle tait aussi qu'aucun moyen n'est accepté : c'est au producteur de le régler, et
	 * l'adhérent n'y peut rien. Sans `$minimum`, elle tait le minimum par échéance, que les cartes du
	 * choix ont déjà appliqué à ses nombres (planche amap-b25-minimum, Q3).
	 */
	public static function getRulePayment(Contract $eContract, ?array $counts = NULL, bool $missing = TRUE, bool $minimum = TRUE): string {

		$terms = self::getRulePaymentTerms($eContract, $counts, $missing, $minimum);

		if(isset($terms['missing'])) {
			$terms['missing'] = '<span class="util-empty">'.$terms['missing'].'</span>';
		}

		return mb_ucfirst(implode(', ', $terms));

	}

	/**
	 * Les termes de la phrase du règlement (`getRulePayment()`), dans son ordre et sans majuscule.
	 * Celui qui dit qu'aucun moyen n'est accepté a sa clé, `missing` : la relecture d'un brouillon
	 * le met en valeur sur la rangée que la publication attend (`getRules()`).
	 */
	protected static function getRulePaymentTerms(Contract $eContract, ?array $counts = NULL, bool $missing = TRUE, bool $minimum = TRUE): array {

		$terms = ['mode' => self::p('paymentMode')->values[$eContract['paymentMode']]];

		if($eContract['paymentMode'] === Contract::INVOICE) {
			$terms['invoicing'] = s("facturé {value}", self::p('invoicing')->values[$eContract['invoicing']]);
		}

		// Sans nombre coché, l'adhérent règle en autant de fois que le contrat a d'échéances, et la
		// ligne des échéances le dit déjà.
		$counts ??= ($eContract['paymentCounts'] === NULL) ? [] : $eContract['paymentCounts'];

		if($eContract->asksPaymentCounts() and $counts !== []) {
			$terms['counts'] = self::getRulePaymentCounts($counts);
		}

		if($minimum and $eContract->getPaymentMin() !== NULL) {
			$terms['minimum'] = s("au moins {value} par échéance", \util\TextUi::money($eContract->getPaymentMin(), precision: 0));
		}

		if($eContract['cMethodAccepted']->notEmpty()) {
			$terms['methods'] = self::getRulePaymentMethods($eContract['cMethodAccepted'], $eContract['paymentCheckOrder']);
		} else if($missing and $eContract->asksPaymentMethods()) {
			$terms['missing'] = s("aucun moyen accepté");
		}

		// Le chèque accepté porte son ordre, sans lui l'ordre réglé est dit à part.
		if($eContract['paymentCheckOrder'] !== NULL and $eContract['cMethodAccepted']->contains(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::CHECK) === FALSE) {
			$terms['checkOrder'] = s("chèques à l'ordre de {value}", encode($eContract['paymentCheckOrder']));
		}

		return $terms;

	}

	/**
	 * Les moyens acceptés dans la phrase du règlement, « par chèque à l'ordre de … ou en espèces ». La
	 * carte, quelle qu'elle soit, se dit « par carte » comme dans `getPaymentWords()`. Un moyen que la
	 * structure a nommé elle-même garde son nom et sa casse après « par » (`getPaymentMethods()`).
	 */
	protected static function getRulePaymentMethods(\Collection $cMethod, ?string $checkOrder): string {

		$words = [];

		foreach($cMethod as $eMethod) {

			$word = match($eMethod['fqn']) {
				\payment\MethodLib::CHECK => ($checkOrder === NULL) ? s("par chèque") : s("par chèque à l'ordre de {value}", encode($checkOrder)),
				\payment\MethodLib::CASH => s("en espèces"),
				\payment\MethodLib::CARD, \payment\MethodLib::SUMUP_CARD, \payment\MethodLib::ONLINE_CARD => s("par carte"),
				\payment\MethodLib::TRANSFER => s("par virement"),
				\payment\MethodLib::DIRECT_DEBIT => s("par prélèvement"),
				\payment\MethodLib::BILL_EXCHANGE => s("par effet de commerce"),
				default => s("par {value}", \payment\MethodUi::getName($eMethod))
			};

			if(in_array($word, $words) === FALSE) {
				$words[] = $word;
			}

		}

		$last = array_pop($words);

		return ($words === []) ? $last : s("{list} ou {last}", ['list' => implode(', ', $words), 'last' => $last]);

	}

	/** « en 1 ou 4 fois », les nombres de règlements que le contrat propose, rangés à l'écriture. */
	public static function getRulePaymentCounts(array $paymentCounts): string {

		$last = array_pop($paymentCounts);

		return p("en {value} fois", "en {value} fois", $last, [
			'value' => ($paymentCounts === []) ? $last : s("{list} ou {last}", ['list' => implode(', ', $paymentCounts), 'last' => $last])
		]);

	}

	/**
	 * Les échéances d'un contrat, nommées : le nombre seul ne dit pas quand l'adhérent règle
	 * (arbitrage sur G10-10). Ce sont celles que l'adhérent règle (`ContractLib::fillScheduleDates()`),
	 * et la dernière se nomme quand elle tombe à la fin du contrat.
	 */
	public static function getRulePaymentDates(Contract $eContract): string {

		$dates = array_map(fn(string $dueDate) => ($dueDate === $eContract['endAt'])
			? s("à la fin du contrat, le {value}", \util\DateUi::numeric($dueDate, \util\DateUi::DATE))
			: s("le {value}", \util\DateUi::numeric($dueDate, \util\DateUi::DATE)), $eContract['scheduleDates']);
		$last = array_pop($dates);

		return ($dates === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $dates), 'last' => $last]);

	}

	/**
	 * Le libellé des dates du règlement, sur la fiche du contrat et sa relecture : les modes qui en
	 * demandent (`Contract::asksPaymentDates()`) les règlent en échéances.
	 */
	public static function getPaymentDatesLabel(Contract $eContract): string {

		return match($eContract['paymentMode']) {
			Contract::SCHEDULE => s("Échéances")
		};

	}

	/**
	 * Les échéances d'une copie, nommées sous la période que le panneau de duplication propose
	 * (`duplicate()`) : celles de la source posées sur la période (`ContractLib::fillPeriodSchedule()`).
	 * Rien sous un mode sans échéance ni pour un contrat sans date, que la fiche ne nomme pas non plus.
	 */
	public static function getPaymentDatesTerms(Contract $eContract): string {

		if(
			$eContract->empty() or
			$eContract->asksPaymentDates() === FALSE or
			$eContract['paymentDates'] === NULL
		) {
			return '';
		}

		return p("Échéance {dates}", "Échéances {dates}", count($eContract['scheduleDates']), ['dates' => self::getRulePaymentDates($eContract)]);

	}

	/**
	 * Ce que le panneau de duplication redit sous les deux dates saisies : les distributions de la
	 * période, puis les échéances de la copie (`getPaymentDatesTerms()`).
	 */
	public static function getDuplicateTerms(\Collection $cDistribution, Contract $eContractCopy): string {

		$paymentDates = self::getPaymentDatesTerms($eContractCopy);

		return self::getTermsDistributions($cDistribution).(($paymentDates === '') ? '' : '<div>'.$paymentDates.'</div>');

	}

	/**
	 * Une saison de paniers s'engage en absences, une commande par date en distributions commandées
	 * (`ContractLib::getRuleProperties()`).
	 */
	protected function getRuleEngagement(Contract $eContract): string {

		return match($eContract['profile']) {
			Contract::SEASON_BASKET => self::getAbsencesEngagement($eContract['absencesMin'], $eContract['absencesMax']),
			Contract::ORDER_BY_DATE => ($eContract['distributionsMin'] === NULL)
				? s("sans minimum de distributions")
				: self::getEngagement($eContract['distributionsMin'], NULL)
		};

	}

	/**
	 * Jusqu'à quand l'adhérent change la commande d'une date, d'après le délai du contrat, sinon celui
	 * de l'AMAP (`Contract::getOrderDaysBefore()`) : « modifiables jusqu'à 4 jours avant chaque
	 * distribution, le mardi à 12:00 ». L'heure est celle que les dates portent et que le contrat
	 * applique (`orderTime`, `DistributionLib::getOrderEndTime()`). La date d'une distribution peut avoir
	 * été déplacée à la main par l'AMAP, c'est donc la règle et non une date que la phrase donne.
	 *
	 * À 0 jour, la fermeture tombe au plus tôt de l'heure de l'AMAP et du début du créneau
	 * (`Contract::getOrderDeadline()`), d'où « jusqu'au début de chaque distribution, au plus tard à
	 * 20:00 », l'heure de l'AMAP servant de plafond.
	 */
	public static function getOrderDeadlineText(Contract $eContract): string {
		return implode(', ', self::getOrderDeadlineTerms($eContract));
	}

	/**
	 * Les termes de la phrase du délai (`getOrderDeadlineText()`) : le délai, puis le jour et l'heure,
	 * que la relecture d'un brouillon met sous lui (`getRules()`).
	 */
	protected static function getOrderDeadlineTerms(Contract $eContract): array {

		$days = $eContract['orderDaysBefore'];

		if($days === NULL) {
			return [s("modifiables jusqu'à la distribution")];
		}

		if($days === 0) {
			return [s("modifiables jusqu'au début de chaque distribution"), s("au plus tard à {time}", ['time' => $eContract['eConfiguration']->getOrderEndTime()])];
		}

		$weekday = $eContract['orderWeekday'];

		return [
			p("modifiables jusqu'à {value} jour avant chaque distribution", "modifiables jusqu'à {value} jours avant chaque distribution", $days),
			($weekday === NULL)
				? s("à {time}", ['time' => $eContract['orderTime']])
				: s("le {day} à {time}", ['day' => lcfirst(\util\DateUi::getDayName($weekday)), 'time' => $eContract['orderTime']])
		];

	}

	/**
	 * L'engagement d'une saison de paniers en une phrase, la même sur la dernière marche, la fiche du
	 * contrat, le compteur de la page de souscription et la carte d'un contrat ouvert : « au plus 4
	 * absences », « entre 2 et 4 absences », « aucune absence », « sans limite d'absences » (décidé le
	 * 2026-11-25, planche amap-b12-absences). Les bornes sont celles du contrat : le minimum vaut au
	 * moins 1 (`Contract::absencesMin`), donc un nombre exact laisse au moins une absence.
	 */
	public static function getAbsencesEngagement(?int $minimum, ?int $maximum): string {

		if($maximum === 0) {
			return s("aucune absence");
		}

		if($minimum === NULL and $maximum === NULL) {
			return s("sans limite d'absences");
		}

		if($maximum === NULL) {
			return p("au moins {value} absence", "au moins {value} absences", $minimum);
		}

		if($minimum === NULL) {
			return p("au plus {value} absence", "au plus {value} absences", $maximum);
		}

		if($minimum === $maximum) {
			return p("exactement {value} absence", "exactement {value} absences", $maximum);
		}

		return s("entre {minimum} et {maximum} absences", ['minimum' => $minimum, 'maximum' => $maximum]);

	}

	/**
	 * L'engagement d'une commande par date en une phrase : « au moins 8 distributions ». Chaque écran
	 * passe le minimum qu'il annonce, celui du contrat ou celui que ce qui reste à prendre laisse
	 * (`SubscriptionLib::getDistributionsMin()`).
	 */
	public static function getEngagement(?int $minimum, ?int $maximum): string {

		if($minimum === NULL and $maximum === NULL) {
			return s("ni minimum ni maximum de distributions");
		}

		if($maximum === NULL) {
			return p("au moins {value} distribution", "au moins {value} distributions", $minimum);
		}

		if($minimum === NULL) {
			return p("au plus {value} distribution", "au plus {value} distributions", $maximum);
		}

		if($minimum === $maximum) {
			return p("exactement {value} distribution", "exactement {value} distributions", $maximum);
		}

		return s("entre {minimum} et {maximum} distributions", ['minimum' => $minimum, 'maximum' => $maximum]);

	}

	/**
	 * Le refus d'un minimum de distributions qui dépasse la période (`Contract::distributionsMin.tooHigh`),
	 * dont le cas sans distribution sert aussi aux absences (`getAbsencesTooHighRefusal()`).
	 *
	 * ⚠️ Le cas zéro se dit à part : en français, `p()` sert le singulier pour 0 comme pour 1
	 * (`Language::getType()`), et « ne couvre qu'une distribution » serait faux là où il n'y en a
	 * aucune, c'est-à-dire précisément quand la période est à refaire.
	 */
	public static function getDistributionsTooHighRefusal(Contract $eContract): string {

		return $eContract['cDistribution']->empty()
			? s("La période du contrat ne couvre aucune distribution que vous teniez. Reprenez ses dates.")
			: p("La période du contrat ne couvre qu'une distribution.", "La période du contrat ne couvre que {value} distributions.", $eContract['cDistribution']->count());

	}

	/**
	 * Le refus d'un minimum ou d'un maximum d'absences qui atteint le nombre de distributions
	 * (`Contract::absencesMin.tooHigh`, `Contract::absencesMax.tooHigh`), que l'aide sous le maximum dit
	 * aussi avant l'enregistrement (`getAbsencesInfo()`). Une souscription retient au moins une date.
	 */
	public static function getAbsencesTooHighRefusal(Contract $eContract): string {

		$distributions = $eContract['cDistribution']->count();

		return match($distributions) {
			0 => self::getDistributionsTooHighRefusal($eContract),
			1 => s("Le contrat compte une seule distribution, donc aucune absence."),
			default => p(
				"Le contrat compte {distributions} distributions, donc {value} absence au plus.",
				"Le contrat compte {distributions} distributions, donc {value} absences au plus.",
				$distributions - 1,
				['distributions' => $distributions]
			)
		};

	}

	/** Le refus d'un minimum d'absences au-dessus du maximum (`Contract::absencesMin.aboveMaximum`), que l'aide sous le maximum dit aussi. */
	public static function getAbsencesAboveMaximumRefusal(): string {
		return s("Le minimum d'absences ne peut pas être supérieur au maximum.");
	}

	/**
	 * L'aide sous le maximum d'absences d'une saison de paniers : ce que les deux bornes laissent
	 * retenir à l'adhérent sur les distributions de la période, « Sur 31 distributions, l'adhérent en
	 * retient au moins 27, et ses absences sont déduites du montant du contrat. », et ce que le
	 * minimum devient pour un adhérent qui entre en cours de contrat (`SubscriptionLib::getAbsencesBefore()`).
	 * En report, le contrat n'a pas de minimum (`Contract::absencesMin.postponed`), et l'aide dit le
	 * maximum : « Sur 12 distributions, l'adhérent en reporte au plus 3 et les paie toutes. ».
	 *
	 * Le premier rendu lit les nombres du Lib (`ContractLib::prepareSettings()`), et le script les
	 * recompte pendant la saisie (`AmapContract.refreshAbsences()`) : les deux remplissent les mêmes
	 * phrases (`getAbsencesLabels()`) selon la même règle. Sans période, le contrat ne compte encore
	 * aucune distribution, et l'aide dit que le nombre attend la période.
	 */
	public static function getAbsencesInfo(Contract $eContract): string {

		$minimum = ($eContract['absence'] === Contract::POSTPONE) ? NULL : $eContract['absencesMin'];
		$maximum = $eContract['absencesMax'];

		if($eContract->hasPeriod() === FALSE) {
			$text = s("Le nombre d'absences dépend de la période du contrat, à choisir d'abord.");
		} else {

			$labels = self::getAbsencesLabels($eContract);
			$total = $eContract['distributionsTotal'];

			if($minimum === NULL and $maximum === NULL) {
				$text = $labels['empty'];
			} else if(($minimum !== NULL and $minimum >= $total) or ($maximum !== NULL and $maximum >= $total)) {
				$text = $labels['too-high'];
			} else if($minimum !== NULL and $maximum !== NULL and $minimum > $maximum) {
				$text = $labels['above-maximum'];
			} else if($maximum === 0) {
				$text = $labels['none'];
			} else {

				$keptMin = ($maximum === NULL) ? NULL : $total - $maximum;
				$keptMax = ($minimum === NULL) ? NULL : $total - $minimum;

				if($keptMax === NULL) {
					$kept = strtr($labels['kept-at-least'], ['{value}' => $keptMin]);
				} else if($keptMin === NULL) {
					$kept = strtr($labels['kept-at-most'], ['{value}' => $keptMax]);
				} else if($keptMin === $keptMax) {
					$kept = strtr($labels['kept-exactly'], ['{value}' => $keptMin]);
				} else {
					$kept = strtr($labels['kept-between'], ['{minimum}' => $keptMin, '{maximum}' => $keptMax]);
				}

				// Le report n'a pas de minimum (`Contract::absencesMin.postponed`) : sa phrase dit le maximum.
				$text = strtr($labels[$eContract['absence']], ['{kept}' => $kept, '{maximum}' => $maximum]);

			}

			if($eContract['subscriptionLate'] === Contract::PRORATA and $minimum !== NULL and $text !== $labels['too-high'] and $text !== $labels['above-maximum']) {
				$text .= ' '.$labels['late-'.Contract::PRORATA];
			}

		}

		return \util\FormUi::info($text, id: 'amap-contract-absences');

	}

	/**
	 * Ce que le script lit pour recompter l'aide sous le maximum (`AmapContract.refreshAbsences()`) :
	 * les distributions de la période, le régime d'absence et l'entrée en cours de contrat
	 * enregistrés, que le panneau de l'engagement ne porte pas en champs, et les phrases de l'aide.
	 * Rien sur un contrat sans période, dont l'aide ne compte rien.
	 */
	protected static function getAbsencesAttributes(Contract $eContract): array {

		if($eContract['profile'] !== Contract::SEASON_BASKET or $eContract->hasPeriod() === FALSE) {
			return [];
		}

		$attributes = [
			'data-distributions' => $eContract['distributionsTotal'],
			'data-absence' => $eContract['absence'],
			'data-postpone' => Contract::POSTPONE,
			'data-subscription-late' => $eContract['subscriptionLate']
		];

		foreach(self::getAbsencesLabels($eContract) as $name => $label) {
			$attributes['data-label-'.$name] = $label;
		}

		return $attributes;

	}

	/**
	 * Les phrases de l'aide sous le maximum, chacune écrite une fois pour le premier rendu et pour le
	 * script. Le nombre de distributions de la période est déjà dans la phrase, il ne change pas
	 * pendant la saisie ; `{kept}` reçoit le fragment de ce que l'adhérent retient, choisi par les
	 * bornes saisies. Les phrases d'absence sont rangées sous la valeur du régime, l'entrée en cours de
	 * contrat sous la sienne, pour que le script les trouve sans connaître les valeurs du schéma.
	 */
	protected static function getAbsencesLabels(Contract $eContract): array {

		$total = $eContract['distributionsTotal'];
		$values = ['kept' => '{kept}', 'value' => '{value}', 'minimum' => '{minimum}', 'maximum' => '{maximum}'];

		return [
			'empty' => s("Laissé vide, les absences ne sont pas limitées."),
			'too-high' => self::getAbsencesTooHighRefusal($eContract),
			'above-maximum' => self::getAbsencesAboveMaximumRefusal(),
			'none' => p("Sur {value} distribution, l'adhérent la retient, sans absence.", "Sur {value} distributions, l'adhérent les retient toutes, sans absence.", $total),
			'kept-at-least' => s("au moins {value}", $values),
			'kept-at-most' => s("au plus {value}", $values),
			'kept-exactly' => s("exactement {value}", $values),
			'kept-between' => s("entre {minimum} et {maximum}", $values),
			Contract::POSTPONE => p("Sur {value} distribution, l'adhérent en reporte au plus {maximum} et la paie.", "Sur {value} distributions, l'adhérent en reporte au plus {maximum} et les paie toutes.", $total, ['maximum' => '{maximum}']),
			Contract::DEDUCT => p("Sur {value} distribution, l'adhérent en retient {kept}, et ses absences sont déduites du montant du contrat.", "Sur {value} distributions, l'adhérent en retient {kept}, et ses absences sont déduites du montant du contrat.", $total, ['kept' => '{kept}']),
			'late-'.Contract::PRORATA => s("Pour un adhérent qui entre en cours de contrat, chaque distribution passée compte comme une absence pour atteindre le minimum.")
		];

	}

	protected function getRuleAbsences(Contract $eContract): array {

		// Le nombre d'absences est dans la ligne « Engagement » (`getRuleEngagement()`).
		$terms = [];

		$terms[] = s("livraison {value}", self::p('absence')->values[$eContract['absence']]);

		$terms[] = ($eContract['absenceDelay'] === 0)
			? s("posées jusqu'au jour de la distribution")
			: p("posées jusqu'à {value} jour avant", "posées jusqu'à {value} jours avant", $eContract['absenceDelay']);

		return $terms;

	}

	protected function getRuleChange(Contract $eContract): array {

		if($eContract['changeDelay'] === NULL) {
			return [s("l'adhérent ne le demande pas")];
		}

		return [s("sur demande au producteur"), s("jusqu'à {value}", self::getChangeDistribution($eContract['changeRank']))];

	}

	/**
	 * La distribution de la souscription jusqu'à laquelle le changement de formule se demande, nommée
	 * par son rang (« la troisième distribution »), comme la planche du thème 16 l'écrit.
	 */
	public static function getChangeDistribution(int $changeDelay): string {

		return match($changeDelay) {
			1 => s("la première distribution"),
			2 => s("la deuxième distribution"),
			3 => s("la troisième distribution"),
			4 => s("la quatrième distribution"),
			5 => s("la cinquième distribution"),
			6 => s("la sixième distribution"),
			7 => s("la septième distribution"),
			8 => s("la huitième distribution"),
			9 => s("la neuvième distribution"),
			10 => s("la dixième distribution"),
			default => s("la {value}e distribution", $changeDelay)
		};

	}

	/**
	 * Une clôture vide laisse souscrire jusqu'à la fin du contrat (`Subscription::getSubscriptionDeadline()`),
	 * mais une entrée en cours de saison refusée ferme dès la première distribution
	 * (`SubscriptionLib::getRefusal()`).
	 */
	protected function getRuleSubscriptions(Contract $eContract): array {

		$terms = [];

		if($eContract['subscriptionEndAt'] !== NULL) {
			$terms[] = s("ouvertes jusqu'au {value}", \util\DateUi::numeric($eContract['subscriptionEndAt'], \util\DateUi::DATE));
		} else {
			$terms[] = match($eContract['subscriptionLate']) {
				Contract::DENIED => s("ouvertes jusqu'à la veille de la première distribution"),
				Contract::PRORATA => s("ouvertes jusqu'à la dernière distribution")
			};
		}

		// Les distributions d'avant l'entrée comptent dans le minimum d'absences
		// (`SubscriptionLib::getDistributionsKeptMax()`).
		$terms[] = match($eContract['subscriptionLate']) {
			Contract::DENIED => s("entrée en cours de contrat refusée"),
			Contract::PRORATA => ($eContract['profile'] === Contract::SEASON_BASKET and $eContract['absencesMin'] !== NULL)
				? s("entrée en cours de contrat au prorata des distributions restantes, chaque distribution passée comptée comme une absence")
				: s("entrée en cours de contrat au prorata des distributions restantes")
		};

		$terms[] = ($eContract['places'] === NULL)
			? s("places sans limite")
			: p("{value} place", "{value} places", $eContract['places']);

		// Sans clôture datée, les souscriptions restent ouvertes jusqu'à la fin du contrat et le délai
		// n'est pas lu (`Subscription::getSubscriptionDeadline()`).
		if($eContract['subscriptionEndAt'] !== NULL and $eContract['subscriptionDelay'] !== NULL) {
			$terms[] = ($eContract['subscriptionDelay'] === 0)
				? s("inscriptions par vous, le bureau ou le référent jusqu'au jour de la clôture")
				: p("inscriptions par vous, le bureau ou le référent jusqu'à {value} jour après la clôture", "inscriptions par vous, le bureau ou le référent jusqu'à {value} jours après la clôture", $eContract['subscriptionDelay']);
		}

		return $terms;

	}

	/**
	 * Les règles qui se contredisent (`ContractLib::getConflicts()`), en tête de la marche. La
	 * publication reste possible : le producteur peut vouloir ce qu'il a réglé.
	 */
	protected function getConflicts(Contract $eContract): string {

		if($eContract['conflicts'] === []) {
			return '';
		}

		$change = fn(string $rule, string $label) => '<a href="'.self::urlUpdateRule($eContract, $rule).'">'.$label.'</a>';

		$h = '';

		foreach($eContract['conflicts'] as $conflict) {

			$h .= match($conflict) {
				ContractLib::CONFLICT_ABSENCES => $this->getConflictAbsences($eContract, $change),
				ContractLib::CONFLICT_LATE => '<p>'.s("Les souscriptions restent ouvertes jusqu'au {end}, mais le contrat refuse l'entrée en cours de contrat, donc plus personne ne pourra souscrire à partir du {start}. Fermez les souscriptions avant la première distribution, ou acceptez l'entrée en cours de contrat.", [
					'end' => \util\DateUi::numeric($eContract['subscriptionEndAt'], \util\DateUi::DATE),
					'start' => \util\DateUi::numeric($eContract['startAt'], \util\DateUi::DATE)
				]).' '.$change(ContractLib::RULE_SUBSCRIPTIONS, s("Changer les souscriptions")).'</p>'
			};

		}

		// `mb-0` : la marche espace ses blocs par son propre écart, que la marge de l'encadré doublerait.
		return \main\DesignUi::getCallout('warning', $h, 'mb-0');

	}

	/**
	 * Les règles d'absence qu'un maximum d'absences à zéro rend lettre morte, dites avec les mots du
	 * réglage, puis les deux issues, qui lèvent chacune la contradiction de `ContractLib::getConflicts()` :
	 * un maximum qui laisse une absence, ou un panier reporté sans délai.
	 */
	protected function getConflictAbsences(Contract $eContract, \Closure $change): string {

		$rules = [];

		if($eContract['absence'] === Contract::DEDUCT) {
			$rules[] = '« '.s("livraison {value}", self::p('absence')->values[Contract::DEDUCT]).' »';
		}

		if($eContract['absenceDelay'] > 0) {
			$rules[] = '« '.p("posées jusqu'à {value} jour avant", "posées jusqu'à {value} jours avant", $eContract['absenceDelay']).' »';
		}

		$h = '<p>'.match(count($rules)) {
			1 => s("Le contrat ne permet aucune absence, donc la règle {value} ne servira jamais.", $rules[0]),
			2 => s("Le contrat ne permet aucune absence, donc les règles {first} et {second} ne serviront jamais.", ['first' => $rules[0], 'second' => $rules[1]])
		}.'</p>';

		$h .= '<ul>';
			$h .= '<li>'.s("Relevez le maximum d'absences, ou laissez-le vide pour ne pas limiter les absences.").' '.$change(ContractLib::RULE_ENGAGEMENT, s("Changer l'engagement")).'</li>';
			$h .= '<li>'.s("Ou passez les absences en report, sans délai de prévenance.").' '.$change(ContractLib::RULE_ABSENCES, s("Changer les absences")).'</li>';
		$h .= '</ul>';

		return $h;

	}

	/**
	 * Le panneau des souscriptions montre l'option après la clôture qu'elle nomme, comme l'onglet
	 * Paramètres. La liste la construit avant, l'étape `subscriptionEndAt.closesOrder` la lisant.
	 */
	protected static function getSubscriptionsDisplayed(array $properties): array {

		if(in_array('subscriptionEndClosesOrder', $properties) === FALSE) {
			return $properties;
		}

		$properties = array_values(array_diff($properties, ['subscriptionEndClosesOrder']));
		array_splice($properties, array_search('subscriptionEndAt', $properties) + 1, 0, ['subscriptionEndClosesOrder']);

		return $properties;

	}

	/**
	 * Le panneau d'une règle relue sur la dernière marche : les champs de l'onglet Paramètres qui la
	 * portent, et rien d'autre, `doUpdateRule` n'écrivant que ceux-là.
	 */
	public function updateRule(Contract $eContract, string $rule, array $properties): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/contract:doUpdateRule', ($rule === ContractLib::RULE_PAYMENT) ? self::getPaymentFormAttributes($eContract) : []);

			$h .= $form->hidden('id', $eContract);
			$h .= $form->hidden('rule', $rule);
			$h .= match($rule) {
				ContractLib::RULE_PAYMENT => self::getPaymentModes($form, $eContract, $properties),
				ContractLib::RULE_SUBSCRIPTIONS => $form->dynamicGroups($eContract, self::getSubscriptionsDisplayed($properties)),
				// Le minimum se montre avant le maximum, que la liste construit d'abord (`absencesMin.aboveMaximum`).
				ContractLib::RULE_ENGAGEMENT => $form->dynamicGroups($eContract, array_values(array_intersect(['absencesMin', 'absencesMax', 'distributionsMin'], $properties))),
				default => $form->dynamicGroups($eContract, $properties)
			};
			// Le règlement tient toute la largeur (`getPaymentModes()`) : le bouton le suit, au lieu de
			// rester seul à la colonne des champs.
			$h .= $form->group(content: $form->submit(s("Enregistrer")), nested: ($rule === ContractLib::RULE_PAYMENT));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-contract-rule',
			title: match($rule) {
				ContractLib::RULE_SUBSCRIPTIONS => s("Les souscriptions"),
				ContractLib::RULE_ENGAGEMENT => s("L'engagement"),
				ContractLib::RULE_ABSENCES => s("Les absences"),
				ContractLib::RULE_PAYMENT => s("Le règlement"),
				ContractLib::RULE_CHANGE => s("Le changement de produit"),
				ContractLib::RULE_ORDERS => s("Les commandes")
			},
			subTitle: encode($eContract['name']),
			body: $h
		);

	}

	/* ------------------------------------------------------------------ la fiche */

	/**
	 * La flèche ramène à la liste des contrats de ce producteur dans cette AMAP, d'où l'on vient, des
	 * deux côtés, et la bande d'une AMAP la nomme en surtitre. La tête n'a de contexte d'aucun côté :
	 * l'autre bout du rattachement (côté ferme, seulement pour une ferme qui sert plusieurs AMAP), le
	 * type de contrat, la période et qui l'a préparé et publié ouvrent ou ferment la fiche des
	 * conditions (`getTerms()`), comme sur toute fiche d'un groupe.
	 */
	public function getHeader(\structure\Structure $eStructure, Producer $eProducer, Contract $eContract, string $side, int $level = 1, bool $help = FALSE): string {

		// Le second terme n'est pas un doublon du premier : `assertPublish()` pèse le droit et
		// l'état du contrat, jamais un compte sur une table fille, qu'un `accept*` referait à
		// chaque rendu et que `ModuleApi` ne pourrait pas préparer. Le refus définitif reste celui
		// de `ContractLib::publish()`, qui lit la même liste.
		$create = ($eContract->assertPublish() and $eContract->getPublishRefusals() === [])
			? '<a data-ajax="/amap/contract:doPublish" post-id="'.$eContract['id'].'" data-confirm="'.self::getPublishConfirm($eContract).'" class="btn btn-secondary">'.s("Publier").'</a>'
			: '';

		$tools = ($eContract['invoicePeriods'] !== [] or $eContract['invoiceMixed'] > 0) ? self::getInvoiceMenu($eContract) : '';

		// Une seule pastille dans la tête : à côté de « Publier », elle mène à la partie qui le dit, la
		// tête la range après lui (`DesignUi::getPageHeader()`).
		$tools .= HelpUi::getButton(($create === '') ? 'contract' : 'contract-publish', $help);

		return \main\DesignUi::getPageHeader(
			encode($eContract['name']),
			state: self::getStageBadge($eContract),
			back: self::url($eStructure, $eProducer),
			tools: $tools,
			create: $create,
			settings: self::getGear($eContract, $side),
			backLabel: ($side === Contract::AMAP) ? s("Contrats") : '',
			level: $level
		);

	}

	/**
	 * Qui a préparé le contrat et qui l'a publié, lus des deux côtés. Un contrat créé avant que
	 * `createdBy` soit renseigné, ou publié avant `publishedBy`, n'a rien à dire, et la ligne se tait
	 * plutôt que d'annoncer un auteur inconnu. Les noms viennent de `ContractLib::getByProducerAndId()`.
	 */
	public static function getTraces(Contract $eContract): string {

		$traces = [];

		// Qui prépare et publie lui-même n'est nommé qu'une fois, sur la publication, le geste qui
		// ouvre le contrat aux adhérents.
		$preparedByPublisher = (
			$eContract['publishedBy']->notEmpty() and
			$eContract['createdBy']->is($eContract['publishedBy'])
		);

		if($eContract['createdBy']->notEmpty() and $preparedByPublisher === FALSE) {
			$traces[] = s("Préparé le {date} par {user}", [
				'date' => \util\DateUi::numeric($eContract['createdAt'], \util\DateUi::DATE),
				'user' => $eContract['createdBy']->getName()
			]);
		}

		if($eContract['publishedBy']->notEmpty()) {
			$traces[] = s("Publié le {date} par {user}", [
				'date' => \util\DateUi::numeric($eContract['publishedAt'], \util\DateUi::DATE),
				'user' => $eContract['publishedBy']->getName()
			]);
		}

		return implode(' · ', $traces);

	}

	/**
	 * Ce que l'adhérent signe, sous les onglets de la fiche : les formules, le point, les dates. Un
	 * rang sans valeur ne paraît pas, comme les tuiles qu'il remplace : « sans limite » ou « sans
	 * date » répondent à une question que personne ne pose.
	 *
	 * Les rangs suivent l'ordre de l'ouverture d'un contrat : type, période, produits (décidé le
	 * 2026-11-23). Le collectif l'ouvre sur le producteur, en lien vers sa page. Une ferme qui ne sert
	 * qu'une AMAP n'a pas à la distinguer, et la flèche de la tête ramène à ses contrats dans cette
	 * AMAP : la fiche ne nomme l'AMAP, en lien vers sa page, que pour une ferme qui en sert plusieurs.
	 * Elle se ferme sur qui a préparé et publié le contrat. La tête ne porte rien de tout cela
	 * (`getHeader()`).
	 *
	 * Le type se lit par l'intitulé que la première marche de l'ouverture a offert, sur le même côté
	 * (`getProfileTitle()`).
	 *
	 * Chaque formule porte son prix et son engagement de saison au centime, posés sur la ligne par
	 * `ContractProductLib::fillAmounts()` (`amountByDistributionShown`, `amountByPeriodShown`) : un
	 * adhérent souscrit une formule, donc la somme des lignes ne correspond à aucun panier. Les
	 * montants sont nuls quand la ligne n'a pas de prix ou laisse sa quantité à l'adhérent, et la
	 * formule paraît alors sans montant. Celui de la saison l'est seul tant que le contrat n'a aucune
	 * distribution, et la formule ne dit que son prix.
	 *
	 * Une commande par date ne vend pas de formule : l'adhérent y choisit ses produits à chaque
	 * distribution, et `fillAmounts()` ne lui pose aucun montant de saison.
	 */
	public function getTerms(\structure\Structure $eStructure, Producer $eProducer, Contract $eContract, string $side): string {

		$cPoint = $eContract['cPoint'];

		// Chaque valeur est une phrase ou une liste, qui revient à la ligne dans un rang large.
		$item = fn(string $label, string $value) => \main\DesignUi::getRecordItem($label, $value, class: 'util-record-item-wide');

		$items = match($side) {
			Contract::PRODUCER => ($eProducer['amapsServed'] > 1)
				? [$item(s("AMAP"), '<a href="'.ListUi::urlAmap($eStructure, $eProducer).'">'.\Asset::icon('people').' '.encode($eProducer['amap']['name']).'</a>')]
				: [],
			Contract::AMAP => [$item(s("Producteur"), '<a href="'.ProducerUi::urlSheet($eProducer).'">'.encode($eProducer['producer']['name']).'</a>')]
		};

		$items[] = $item(s("Type"), self::getProfileTitle($eContract['profile'], $side));
		$items[] = $item(s("Période"), self::getTermsDistributions($eContract['cDistribution'], $eContract));
		$items[] = $this->getTermsProductsItem($eContract, class: 'util-record-item-wide');

		if($eContract['profile'] === Contract::SEASON_BASKET) {
			$items[] = $item(s("Engagement"), mb_ucfirst(self::getAbsencesEngagement($eContract['absencesMin'], $eContract['absencesMax'])));
		}

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			$items[] = $item(s("Commandes"), mb_ucfirst(self::getOrderDeadlineText($eContract)));
		}

		if($cPoint->notEmpty()) {
			$items[] = $item(p("Point de retrait", "Points de retrait", $cPoint->count()), implode('<br/>', $cPoint->makeArray(fn(\shop\Point $ePoint) => encode($ePoint['name']))));
		}

		$subscriptions = $this->getTermsSubscriptions($eContract);

		if($subscriptions !== '') {
			$items[] = $item(s("Souscriptions"), $subscriptions);
		}

		$h = \main\DesignUi::getRecord('<ul class="util-record-list">'.implode('', $items).'</ul>', 'plain');

		$traces = self::getTraces($eContract);

		if($traces !== '') {
			$h .= '<div class="util-annotation mt-1">'.$traces.'</div>';
		}

		return $this->getTermsFold($h, stick: TRUE);

	}

	/**
	 * La clôture et les places en un rang, comme l'option « Souscriptions » de la relecture qui clôt
	 * l'ouverture d'un contrat.
	 *
	 * Avec plusieurs places libres, la date est celle de la première qui se libère
	 * (`SubscriptionLib::getPlaceFreeFrom()`). Une AMAP fermée ne prend plus de souscription : les
	 * places restantes n'y ont plus de sens, et le badge dit pourquoi.
	 */
	protected function getTermsSubscriptions(Contract $eContract): string {

		$terms = [];

		if($eContract['subscriptionEndAt'] !== NULL) {
			$terms[] = s("jusqu'au {value}", \util\DateUi::textual($eContract['subscriptionEndAt'], \util\DateUi::DATE));
		}

		if($eContract['places'] !== NULL and $eContract->acceptNewSubscription()) {

			// Un contrat au-delà de ses places en a un nombre négatif de restantes. L'espace insécable
			// garde le dernier nombre avec « sur » au téléphone.
			$terms[] = ($eContract['placesLeft'] <= 0)
				? s("complet")
				: p("{value} place restante sur&nbsp;{places}", "{value} places restantes sur&nbsp;{places}", $eContract['placesLeft'], ['places' => $eContract['places']]);

			if($eContract['placeFreeFrom'] !== NULL) {
				$terms[] = p("libre à partir du {date}", "la première libre à partir du {date}", $eContract['placesLeft'], ['date' => ContractWaitingUi::getDay($eContract['placeFreeFrom'])]);
			}

		}

		return implode(', ', $terms);

	}

	/**
	 * Le bloc replié des conditions de la fiche, collé en tête au téléphone par `stick-xs`.
	 */
	protected function getTermsFold(string $content, bool $stick): string {

		$h = \main\DesignUi::getFold('<h3>'.\main\DesignUi::getFoldHead(s("Conditions du contrat")).'</h3>', $content, class: 'util-block'.($stick ? ' stick-xs' : '').' util-fold-sm-down');

		return $h;

	}

	/**
	 * Le rang des produits d'une fiche à branches, un produit par ligne sous la forme de
	 * `getTermsFormula()`. `$action` et `$class` passent à `getRecordItem()` le geste du rang et sa
	 * déclinaison, `$price` passe à `getTermsFormula()`.
	 */
	protected function getTermsProductsItem(Contract $eContract, string $action = '', string $class = '', bool $price = FALSE): string {

		$cContractProduct = $eContract['cContractProduct'];

		if($cContractProduct->empty()) {
			return '';
		}

		$label = match($eContract['profile']) {
			Contract::SEASON_BASKET => p("Produit", "Produits", $cContractProduct->count()),
			Contract::ORDER_BY_DATE => p("Produit proposé", "Produits proposés", $cContractProduct->count())
		};

		return \main\DesignUi::getRecordItem($label, implode('<br/>', $cContractProduct->makeArray(fn(ContractProduct $eContractProduct) => $this->getTermsFormula($eContract, $eContractProduct, $price))), $action, $class);

	}

	/**
	 * Un produit sans image n'a pas de vignette : le disque gris de `getVignette()` n'en dit rien. La
	 * vignette est un `<div>`, qu'une fiche à branches met en ligne à partir de 768 px quand il est enfant
	 * direct de la valeur (`.util-record-branches .util-record-value > :is(div, .util-annotation)`,
	 * `component.css`) : le disque y perdrait sa largeur, d'où le `<span>` qui l'enveloppe.
	 *
	 * Un produit commandé date par date n'a pas de montant de saison, et la fiche publiée tait son
	 * prix. `$price` le dit avant ses bornes, sur la relecture d'un brouillon (`getRules()`) : c'est
	 * son prix unitaire, la quantité n'étant pas au contrat.
	 */
	protected function getTermsFormula(Contract $eContract, ContractProduct $eContractProduct, bool $price = FALSE): string {

		$eProduct = $eContractProduct['product'];

		$h = ($eProduct['vignette'] === NULL) ? '' : '<span>'.\product\ProductUi::getVignette($eProduct, '1.5rem', public: TRUE).'</span> ';
		$h .= ContractProductUi::getName($eContractProduct);

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {

			$terms = $price ? [ContractProductUi::getPrice($eContractProduct)] : [];

			$bounds = ContractProductUi::getOrderBounds($eContractProduct);
			if($bounds !== NULL) {
				$terms[] = $bounds;
			}

			if($terms !== []) {
				$h .= ' <span class="color-muted">'.implode(' ', $terms).'</span>';
			}

		}

		if($eContractProduct['amountByPeriodShown'] !== NULL) {
			$h .= ' <span class="color-muted">'.s("{price} par distribution, <b>{amount}</b> sur le contrat", [
				'price' => \util\TextUi::money($eContractProduct['amountByDistributionShown']),
				'amount' => \util\TextUi::money($eContractProduct['amountByPeriodShown'])
			]).'</span>';
		} else if($eContractProduct['amountByDistributionShown'] !== NULL) {
			$h .= ' <span class="color-muted">'.s("{price} par distribution", [
				'price' => \util\TextUi::money($eContractProduct['amountByDistributionShown'])
			]).'</span>';
		}

		return $h;

	}

	/** Deux bornes en toutes lettres, l'année écrite une fois, sauf sur une période qui passe le 31 décembre. */
	public static function getDatesTextual(string $start, string $end): array {

		return [
			'start' => \util\DateUi::textual($start, (substr($start, 0, 4) === substr($end, 0, 4)) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE),
			'end' => \util\DateUi::textual($end, \util\DateUi::DATE)
		];

	}

	/**
	 * Le nombre de dates, nommées par leur jour quand elles tombent toutes le même, puis la première
	 * et la dernière : c'est ce que le producteur vérifie d'abord sur une saison.
	 *
	 * Sans aucune date, un contrat passé en argument donne ses bornes saisies : sur la fiche du contrat
	 * (`getTerms()`), le rang « Période » d'un contrat sans distribution garde ainsi une valeur.
	 */
	public static function getTermsDistributions(\Collection $cDistribution, Contract $eContract = new Contract()): string {
		return implode(', ', self::getTermsDistributionsTerms($cDistribution, $eContract));
	}

	/**
	 * Les termes de la période (`getTermsDistributions()`) : le nombre de dates, puis leurs bornes, que
	 * la relecture d'un brouillon met sous lui (`getRules()`).
	 */
	protected static function getTermsDistributionsTerms(\Collection $cDistribution, Contract $eContract = new Contract()): array {

		$count = $cDistribution->count();

		if($count === 0) {

			$none = ($eContract->notEmpty() and $eContract->hasPeriod())
				? s("Aucune {period}", ['period' => self::getPeriod($eContract)])
				: s("Aucune sur la période");

			return ['<span class="color-muted">'.$none.'</span>'];

		}

		$first = $cDistribution->first()['shopDate']['deliveryDate'];

		if($count === 1) {
			return [s("Une distribution"), s("le {date}", ['date' => \util\DateUi::textual($first, \util\DateUi::DATE)])];
		}

		$weekday = self::getHeldWeekday($cDistribution);

		$last = $cDistribution->last()['shopDate']['deliveryDate'];

		$dates = s("du {start} au {end}", self::getDatesTextual($first, $last));

		if($weekday === NULL) {
			return [s("{count} distributions", ['count' => $count]), $dates];
		}

		return [s("{count} {days}", ['count' => $count, 'days' => self::getWeekdayPlural($weekday)]), $dates];

	}

	protected static function getWeekdayPlural(int $weekday): string {

		return match($weekday) {
			1 => s("lundis"),
			2 => s("mardis"),
			3 => s("mercredis"),
			4 => s("jeudis"),
			5 => s("vendredis"),
			6 => s("samedis"),
			7 => s("dimanches")
		};

	}

	/**
	 * La roue du titre : écrire aux adhérents d'abord, ce qui reproduit ensuite, ce qui détruit enfin,
	 * sous son bandeau. Sans aucune de ses entrées, pas de roue.
	 *
	 * Archiver ouvre un panneau et non un `confirm()` : le contrat est ouvert, donc des adhérents y
	 * sont, et le geste leur retire quelque chose. Supprimer garde le sien, un contrat ne se
	 * supprimant qu'en brouillon, où personne d'autre que celui qui clique ne perd rien (la question
	 * qui tranche est écrite dans `main\DesignUi::getDeletePanel()`).
	 */
	protected static function getGear(Contract $eContract, string $side): string {

		// Les deux gestes qui quittent la fiche ramènent du côté d'où ils partent (`page/contract.p.php`).
		$origin = ($side === Contract::AMAP) ? ' post-origin="amap"' : '';


		$campaign = $eContract['eCampaign']->notEmpty();
		$duplicate = $eContract->assertDuplicate();
		$renew = ($side === Contract::PRODUCER and $eContract->assertRenew() and $eContract['hasRenewSources']);
		$archive = $eContract->assertArchive();
		$delete = $eContract->assertDelete();

		if($campaign === FALSE and $duplicate === FALSE and $renew === FALSE and $archive === FALSE and $delete === FALSE) {
			return '';
		}

		$items = '';

		if($campaign) {

			$items .= CampaignUi::getItem($eContract['eCampaign'], s("Écrire aux adhérents du contrat"), s("Aucun adhérent du contrat ne peut recevoir d'e-mail."));

			if($duplicate or $renew or $archive or $delete) {
				$items .= '<div class="dropdown-divider"></div>';
			}

		}

		if($duplicate) {
			$items .= '<a href="'.self::urlDuplicate($eContract, $side).'" class="dropdown-item">'.s("Dupliquer ce contrat").'</a>';
		}

		if($renew) {
			$items .= '<a href="'.self::urlRenew($eContract).'" class="dropdown-item">'.s("Inviter à re-souscrire").'</a>';
		}

		if($archive or $delete) {

			if($duplicate or $renew) {
				$items .= '<div class="dropdown-divider"></div>';
			}

			$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
		}

		if($archive) {
			$items .= '<a href="'.self::urlArchive($eContract, $side).'" class="dropdown-item">'.s("Archiver ce contrat").'</a>';
		}

		if($delete) {
			$items .= '<a data-ajax="/amap/contract:doDelete" post-id="'.$eContract['id'].'"'.$origin.' data-confirm="'.s("Supprimer ce contrat ? Vos produits restent dans votre catalogue.").'" class="dropdown-item">'.s("Supprimer ce contrat").'</a>';
		}

		return \main\DesignUi::getGear($items);

	}

	/**
	 * Archiver, pesé plutôt que confirmé. Un contrat ne s'archive qu'ouvert, donc des adhérents y
	 * sont déjà : le geste leur retire quelque chose, et c'est la question qui appelle ce panneau
	 * plutôt qu'un `confirm()` (`main\DesignUi::getDeletePanel()` la pose).
	 *
	 * Pas `getDeletePanel()` pour autant : rien n'est supprimé, le contrat reste lisible et ses
	 * souscriptions avec lui. Ce qui s'arrête, c'est ce qu'il ouvrait, et la carte dit en trois lignes
	 * ce qui s'arrête et ce qui reste. Le bilan ne reste que d'un contrat qui a livré
	 * (`$hasDates`, que `BalanceLib::hasByContract()` relit une fois le contrat archivé).
	 *
	 * L'archivage solde le contrat : le panneau montre d'abord ce qui reste ouvert
	 * (`BalanceUi::getOpenTable()`), sans retenir le bouton, une cagnotte à recharger se réglant
	 * aussi après. Le bureau qui archive à la place du producteur peut le prévenir avec son bilan
	 * (`$notify`, posé par la page sur le côté `$side`).
	 */
	public function archive(Contract $eContract, array $open, string $side, bool $hasDates, bool $notify): \Panel {

		$eContract->expects(['name', 'producer' => ['producer' => ['name']]]);

		// Le seul champ à libellé est l'envoi du bilan : sans lui, sur deux colonnes, le bouton tomberait
		// derrière une cellule de libellé vide.
		$form = new \util\FormUi(['columns' => $notify ? 2 : 1]);

		$consequences = [
			['icon' => 'lock', 'text' => s("Plus de souscription")]
		];

		$rest = [
			s("Engagements signés gardés")
		];

		if($hasDates) {
			$rest[] = s("Bilan gardé");
		}

		$h = new BalanceUi()->getOpenTable($eContract, $open, $side);

		$h .= $form->openAjax('/amap/contract:doArchive');

			$h .= $form->hidden('id', $eContract);

			if($eContract['origin'] !== NULL) {
				$h .= $form->hidden('origin', $eContract['origin']);
			}

			$h .= \main\DesignUi::getWeigh(
				'danger',
				'box-seam',
				s("Archiver {name}", ['name' => encode($eContract['name'])]),
				NULL,
				$consequences,
				$rest,
				FALSE
			);

			if($notify) {
				$h .= $form->group(
					s("Envoyer son bilan à {value}", encode($eContract['producer']['producer']['name'])),
					$form->yesNo('notify', TRUE)
				);
			}

			$h .= $form->group(content: $form->submit(s("Archiver ce contrat"), ['class' => 'btn btn-danger']));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-contract-archive',
			title: s("Archiver ce contrat"),
			body: $h
		);

	}

	/**
	 * Le geste « Facturer » de l'en-tête : un menu des périodes à facturer, groupées par rythme sous
	 * leur intitulé, une dérogation pouvant donner à un adhérent un autre rythme que le contrat.
	 * Chaque entrée ouvre l'écran de facturation de `selling` sur sa période, qui relit le contrat et
	 * la période dans son adresse (`selling/page/invoice.p.php`).
	 *
	 * Une vente qui porte aussi d'autres lignes n'est sur aucun de ces écrans
	 * (`SaleLib::getIdsForInvoice()`) : le menu la nomme en appoint, sous les périodes, avec le lien des
	 * factures de la structure, où elle se facture avec les ventes de son mois. Quand aucune période n'a
	 * de vente à facturer, la phrase est seule dans le menu (`SaleLib::getInvoicePeriodsWithSales()`).
	 */
	protected static function getInvoiceMenu(Contract $eContract): string {

		$byInvoicing = array_fill_keys([Contract::MONTHLY, Contract::BY_DELIVERY], []);

		foreach($eContract['invoicePeriods'] as $value => $period) {
			$byInvoicing[$period['invoicing']][$value] = $period;
		}

		$h = '<a data-dropdown="bottom-end" class="dropdown-toggle btn btn-outline-secondary">'.\Asset::icon('receipt').' '.s("Facturer").'</a>';
		$h .= '<div class="dropdown-list">';

			$first = TRUE;

			foreach(array_filter($byInvoicing) as $invoicing => $periods) {

				if($first === FALSE) {
					$h .= '<div class="dropdown-divider"></div>';
				}

				$first = FALSE;

				$h .= '<div class="dropdown-subtitle">'.mb_ucfirst(self::p('invoicing')->values[$invoicing]).'</div>';

				foreach($periods as $value => $period) {
					$h .= '<a href="'.self::urlInvoice($eContract, $value).'" class="dropdown-item">'.self::getInvoicePeriod($period).'</a>';
				}

			}

			if($eContract['invoiceMixed'] > 0) {

				$link = '<a href="'.\structure\StructureUi::urlSellingSalesInvoice($eContract['producer']['producer']).'" class="util-link-on-solid">';

				if($first === FALSE) {
					$h .= '<div class="dropdown-divider"></div>';
				}

				$h .= '<div class="dropdown-text dropdown-info">'.p(
					"Une vente porte aussi des lignes qui ne sont pas de ce contrat. Vous pouvez la facturer depuis <link>vos factures</link>, avec les ventes de son mois.",
					"{value} ventes portent aussi des lignes qui ne sont pas de ce contrat. Vous pouvez les facturer depuis <link>vos factures</link>, avec les ventes de leur mois.",
					$eContract['invoiceMixed'],
					['link' => $link]
				).'</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les moyens acceptés d'un contrat en une liste, « Chèque, Espèces », telle que l'adhérent la lit
	 * sur sa souscription et sur le document d'engagement. Les noms gardent leur casse : une
	 * structure nomme elle-même ses moyens, et un nom propre n'y passe pas en minuscules.
	 */
	public static function getPaymentMethods(\Collection $cMethod): string {

		$names = [];

		foreach($cMethod as $eMethod) {
			$names[] = \payment\MethodUi::getName($eMethod);
		}

		return implode(', ', $names);

	}

	/**
	 * Le libellé d'une période de `ContractLib::getInvoicePeriods()`, le même dans le menu et sur
	 * l'écran de facturation.
	 */
	public static function getInvoicePeriod(array $period): string {

		return match($period['invoicing']) {
			Contract::MONTHLY => mb_ucfirst(\util\DateUi::textual($period['month'], \util\DateUi::MONTH_YEAR)),
			Contract::BY_DELIVERY => s("Distribution du {date}", ['date' => \util\DateUi::textual($period['date'], \util\DateUi::DATE)])
		};

	}

	/**
	 * Dupliquer un contrat : son nom, la période où poser la copie, puis ce qui est repris sans changer.
	 *
	 * Le nom et les deux dates se préremplissent sur la copie proposée (`ContractLib::getDuplicateProposed()`),
	 * et les distributions et les échéances de la période se redisent sous les dates à chaque saisie
	 * (`AmapContract.refreshDuplicateTerms()`).
	 *
	 * Sans date tenue à venir, le panneau est `duplicateMissing()`.
	 */
	public function duplicate(Contract $eContract, Contract $eContractNext, \Collection $cDistributionNext): \Panel {

		$eContract->expects(['profile', 'paymentMode', 'producer' => ['producer']]);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/contract:doDuplicate', ['id' => 'amap-contract-duplicate']);

			$h .= $form->hidden('id', $eContract);
			$h .= $form->hidden('origin', GET('origin'));

			$h .= $form->dynamicGroup($eContractNext, 'name');

			$field = '<div class="input-group">';
				$field .= $form->addon(s("À partir du"));
				$field .= $form->date('startAt', $eContractNext['startAt']);
				$field .= $form->addon(s("jusqu'au"));
				$field .= $form->date('endAt', $eContractNext['endAt']);
			$field .= '</div>';
			$field .= '<div class="form-info" id="amap-contract-duplicate-terms">'.self::getDuplicateTerms($cDistributionNext, $eContractNext).'</div>';

			$h .= $form->group(s("Période"), $field, ['data-wrapper' => 'startAt endAt']);

			$h .= $form->group(s("Repris tels quels"), match($eContract['profile']) {
				Contract::SEASON_BASKET => s("les produits et leurs prix, le règlement, les absences, l'engagement et les places"),
				Contract::ORDER_BY_DATE => s("les produits et leurs prix, le règlement, l'engagement et les places")
			});

			$h .= $form->group(content: $form->submit(s("Dupliquer ce contrat")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-contract-duplicate',
			title: s("Dupliquer ce contrat"),
			subTitle: encode($eContract['name']),
			body: $h
		);

	}

	/**
	 * Dupliquer un contrat quand le producteur ne tient aucune date à venir : une copie n'aurait aucune
	 * date, la duplication ne s'ouvre donc pas et le panneau mène à ce qui manque (décidé le 24/09/2026,
	 * comme `DistributionUi::getCollectionMissingWording()`). Ni période ni nom ne se proposent avant.
	 *
	 * - L'AMAP n'a aucune distribution à venir (`distributionsDesignable`) : « Poser les dates » pour
	 *   qui gère l'AMAP (`$eStructureAmap`), le constat seul pour les autres.
	 * - Le producteur ne livre aucune des distributions à venir : le panneau de ses dates, pour qui
	 *   peut les choisir.
	 */
	public function duplicateMissing(Contract $eContract, Producer $eProducer, \structure\Structure $eStructureAmap): \Panel {

		$eContract->expects(['producer' => ['producer']]);
		$eProducer->expects(['distributionsDesignable']);

		if($eProducer['distributionsDesignable'] === 0) {

			$title = s("Aucune distribution à venir");
			$text = s("La copie du contrat porte sur les distributions à venir, que le bureau de l'AMAP doit d'abord poser.");
			$button = ($eStructureAmap->canManage() and $eStructureAmap->acceptAmapDates())
				? '<a href="'.DistributionUi::urlCreateCollection($eStructureAmap).'" class="btn btn-primary">'.s("Poser les dates").'</a>'
				: NULL;

		} else {

			$title = s("{producer} ne livre aucune des distributions à venir", ['producer' => encode($eContract['producer']['producer']['name'])]);
			$text = s("La copie du contrat porte sur les distributions que le producteur livre.");
			// Le panneau recharge l'écran, et parle à qui le lit : le producteur choisit les siennes, le
			// bureau celles du producteur.
			$own = $eContract['producer']['producer']->canManage();
			$button = $eProducer->assertUpdateDates()
				? '<a href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin='.($own ? 'tunnel' : 'distributions').'" class="btn btn-primary">'.\Asset::icon('calendar-check').' '.($own ? s("Choisir mes dates") : s("Choisir ses dates")).'</a>'
				: NULL;

		}

		$h = \main\DesignUi::getBlockEmpty($title, $text, $button ?? '', cta: ($button !== NULL));

		return new \Panel(
			id: 'panel-amap-contract-duplicate',
			title: s("Dupliquer ce contrat"),
			subTitle: encode($eContract['name']),
			body: $h
		);

	}

	/**
	 * Inviter à re-souscrire sur ce contrat les adhérents d'une saison passée : la source au-dessus,
	 * qui sera invité, coché, puis qui est écarté et pourquoi. Rien ne s'écrit ni ne part avant le
	 * bouton.
	 *
	 * Une cible qui ne reçoit pas de souscription n'a pas de formulaire : le panneau dit pourquoi, et
	 * mène à la publication quand c'est le brouillon qui manque (1A).
	 *
	 * `$placesLeft` est `NULL` quand la cible ne limite pas ses places. `$placesReady` est le compte des
	 * places que prendraient les reprises une fois signées (`SubscriptionLib::countPlacesRenewed()`).
	 */
	public function renew(Contract $eContract, \Collection $cContractSource, Contract $eContractSource, \Collection $cSubscriptionSource, ?string $refusal, ?int $placesLeft, int $placesReady = 0): \Panel {

		\Asset::css('amap', 'contract.css');

		if($refusal !== NULL) {
			$h = $this->getRenewRefused($eContract, $refusal);
		} else if($eContractSource->empty()) {
			$h = \main\DesignUi::getBlockEmpty(
				s("Aucune souscription à reprendre"),
				s("Aucun contrat précédent de ce producteur dans cette AMAP n'a de souscription signée à reprendre.")
			);
		} else {
			$h = $this->getRenewSource($eContract, $cContractSource, $eContractSource);
			$h .= $this->getRenewForm($eContract, $eContractSource, $cSubscriptionSource, $placesLeft, $placesReady);
		}

		return new \Panel(
			id: 'panel-amap-contract-renew',
			title: s("Inviter à re-souscrire"),
			subTitle: encode($eContract['name']),
			body: $h
		);

	}

	protected function getRenewRefused(Contract $eContract, string $refusal): string {

		$title = match($refusal) {
			SubscriptionLib::RENEW_DRAFT => s("Ce contrat est encore en brouillon"),
			SubscriptionLib::RENEW_COLLECTIVE_CLOSED => s("Cette AMAP ne prend plus de souscription"),
			SubscriptionLib::RENEW_CLOSED => s("Ce contrat ne reçoit plus de souscription"),
			SubscriptionLib::RENEW_FULL => s("Toutes les places de ce contrat sont prises"),
			SubscriptionLib::RENEW_UNDATED => s("Aucune distribution ne reste à ce contrat")
		};

		$text = match($refusal) {
			SubscriptionLib::RENEW_DRAFT => s("Les adhérents ne peuvent souscrire qu'à un contrat publié."),
			SubscriptionLib::RENEW_COLLECTIVE_CLOSED => s("L'AMAP est fermée. Les souscriptions signées courent jusqu'au terme de leur contrat, et aucune invitation ne part plus."),
			SubscriptionLib::RENEW_CLOSED => s("Le contrat est terminé ou les souscriptions sont closes."),
			SubscriptionLib::RENEW_FULL => s("Un adhérent invité ne pourrait pas signer sa souscription."),
			SubscriptionLib::RENEW_UNDATED => s("Un adhérent invité n'aurait plus aucune distribution à recevoir.")
		};

		$buttons = '';
		$after = '';

		if($refusal === SubscriptionLib::RENEW_DRAFT) {

			// Le producteur retiré garde ses contrats, mais son brouillon ne se publie plus
			// (`acceptPublish()`) : la phrase dit pourquoi le geste manque à qui l'aurait eu.
			if($eContract['producer']['status'] !== Producer::ACTIVE) {
				$after = \util\FormUi::info(self::getPublishRefusal($eContract, Contract::PUBLISH_REFUSED_PRODUCER));
			} else if($eContract->assertPublish()) {
				$buttons = '<a href="'.self::urlPublish($eContract['producer']['producer'], $eContract).'" class="btn btn-primary">'.s("Publier le contrat").'</a>';
			}

		}

		return \main\DesignUi::getBlockEmpty($title, $text, $buttons, after: $after);

	}

	/**
	 * La saison reprise, et les autres au choix quand il y en a plusieurs. Une source archivée se
	 * marque comme une portée close.
	 */
	protected function getRenewSource(Contract $eContract, \Collection $cContractSource, Contract $eContractSource): string {

		$h = '<div class="util-scope-line mb-1">';

			$h .= '<div class="util-scope-line-title">'.encode($eContractSource['name']).'</div>';

			if($cContractSource->count() > 1) {

				$options = [];

				foreach($cContractSource as $eContractOther) {

					$label = '<span>'.encode($eContractOther['name']).'</span>';
					$label .= '<span class="color-muted">'.self::getPeriod($eContractOther).'</span>';

					$options[] = [self::urlRenew($eContract, $eContractOther), $label, $eContractOther['id'] === $eContractSource['id'], NULL, ['class' => 'util-scope-line-item'.($eContractOther['status'] === Contract::ARCHIVED ? ' util-scope-line-item-closed' : '')]];

				}

				$h .= '<div class="util-scope-line-change">';
					$h .= '<div>'.\main\DesignUi::getChipDropdown(s("Changer"), $options).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		$h .= '<p class="color-muted">'.ucfirst(self::getPeriod($eContractSource)).'</p>';

		return $h;

	}

	protected function getRenewForm(Contract $eContract, Contract $eContractSource, \Collection $cSubscriptionSource, ?int $placesLeft, int $placesReady): string {

		$cSubscriptionReady = $cSubscriptionSource->find(fn(Subscription $eSubscription) => $eSubscription['renewal'] === SubscriptionLib::RENEWAL_READY);
		$cSubscriptionExcluded = $cSubscriptionSource->find(fn(Subscription $eSubscription) => $eSubscription['renewal'] !== SubscriptionLib::RENEWAL_READY);

		$excluded = '';

		if($cSubscriptionExcluded->notEmpty()) {

			$excluded .= '<h3 class="mt-2">'.p("{value} adhérent écarté", "{value} adhérents écartés", $cSubscriptionExcluded->count()).'</h3>';

			$excluded .= '<div class="util-table util-table-even amap-contract-renew-excluded util-table-stack mb-1">';

				$excluded .= '<div class="util-table-head">';
					$excluded .= '<div>'.s("Adhérent").'</div>';
					$excluded .= '<div>'.s("Raison").'</div>';
				$excluded .= '</div>';

				foreach($cSubscriptionExcluded as $eSubscription) {

					$excluded .= '<div class="util-table-row">';
						$excluded .= '<div><b>'.encode($eSubscription['customer']->getName()).'</b></div>';
						$excluded .= '<div data-label="'.s("Raison").'">'.match($eSubscription['renewal']) {
							SubscriptionLib::RENEWAL_PRESENT => s("A déjà une souscription sur ce contrat"),
							SubscriptionLib::RENEWAL_PRODUCT => match($eContract['profile']) {
								Contract::SEASON_BASKET => s("Aucun produit de ce contrat ne remplace {name}", ['name' => encode($eSubscription['eProductMissing']['name'])]),
								Contract::ORDER_BY_DATE => s("Aucun produit de ce contrat ne remplace {name}", ['name' => encode($eSubscription['eProductMissing']['name'])])
							},
							SubscriptionLib::RENEWAL_CUSTOMER => s("Ne fait plus partie de l'AMAP"),
							SubscriptionLib::RENEWAL_POINT => s("Le point {name} n'est plus servi", ['name' => encode($eSubscription['shopPoint']['name'])]),
							SubscriptionLib::RENEWAL_PREPARING => p(
								"Sa vente du {dates} n'accepte plus de ligne",
								"Ses ventes des {dates} n'acceptent plus de ligne",
								$eSubscription['cDistributionPreparing']->count(),
								['dates' => implode(', ', $eSubscription['cDistributionPreparing']->makeArray(fn(Distribution $eDistribution) => \util\DateUi::numeric($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DATE)))]
							),
							SubscriptionLib::RENEWAL_EMAIL => s("Sa fiche n'a pas d'adresse e-mail"),
							SubscriptionLib::RENEWAL_REFUSED => s("Sa souscription ne peut pas être reprise sur ce contrat")
						}.'</div>';
					$excluded .= '</div>';

				}

			$excluded .= '</div>';

		}

		$h = '';

		if($cSubscriptionReady->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucun adhérent à inviter"));

			$h .= $excluded;

		} else {

			$form = new \util\FormUi();

			$h .= $form->openAjax('/amap/contract:doRenew');

				$h .= $form->hidden('id', $eContract);
				$h .= $form->hidden('from', $eContractSource);

				$h .= '<h3>'.p("{value} adhérent à inviter", "{value} adhérents à inviter", $cSubscriptionReady->count()).'</h3>';

				// Le dépassement se dit et ne bloque pas : un brouillon ne prend aucune place (CL-37), et
				// c'est `SubscriptionLib::sign()` qui refuse, par `contract.signFull` ou
				// `contract.signPlaces`, la signature qui arrive une fois les places prises. Une
				// souscription prend une place par part quand sa formule porte sa quantité, d'où le
				// compte des places et non celui des adhérents, que la phrase ne nomme donc pas.
				if($placesLeft !== NULL and $placesReady > $placesLeft) {
					$h .= \main\DesignUi::getCallout(
						'warning',
						'<p>'.p(
							"Il ne reste qu'<b>une place</b> sur ce contrat, et il en faudrait {ready}. Un adhérent ne peut signer que s'il reste assez de places pour sa souscription.",
							"Il ne reste que <b>{value} places</b> sur ce contrat, et il en faudrait {ready}. Un adhérent ne peut signer que s'il reste assez de places pour sa souscription.",
							$placesLeft,
							['ready' => $placesReady]
						).'</p>',
						'mb-1'
					);
				}

				// L'intitulé de la colonne nomme aussi la valeur sous 768 px, où l'en-tête part.
				$productLabel = match($eContract['profile']) {
					Contract::SEASON_BASKET => s("Produit"),
					Contract::ORDER_BY_DATE => s("Commande à chaque date")
				};

				$h .= '<div class="util-table util-table-even amap-contract-renew util-table-stack mb-1">';

					$h .= '<div class="util-table-head">';
						$h .= '<div></div>';
						$h .= '<div>'.s("Adhérent").'</div>';
						$h .= '<div>'.$productLabel.'</div>';
						$h .= '<div>'.s("Point de retrait").'</div>';
					$h .= '</div>';

					foreach($cSubscriptionReady as $eSubscription) {

						$h .= '<div class="util-table-row">';

							$h .= \main\DesignUi::getCheckbox('div', '<label>'.$form->inputCheckbox('subscriptions[]', $eSubscription['id'], ['checked' => TRUE]).'</label>');

							$h .= '<div>';
								$h .= '<b>'.encode($eSubscription['customer']->getName()).'</b>';
								if($eSubscription['eCustomerSecondRenewed']->notEmpty()) {
									$h .= '<div class="color-muted">'.s("avec {name}", ['name' => encode($eSubscription['eCustomerSecondRenewed']->getName())]).'</div>';
								}
							$h .= '</div>';

							$h .= '<div data-label="'.$productLabel.'">';
								$h .= match($eContract['profile']) {
									Contract::SEASON_BASKET => $this->getRenewProduct($eSubscription['eProductRenewed'], $eSubscription['product']),
									Contract::ORDER_BY_DATE => $this->getRenewOrder($eSubscription['cSubscriptionDistributionProductRenewed'])
								};
							$h .= '</div>';

							$h .= '<div data-label="'.s("Point de retrait").'">'.encode($eSubscription['shopPoint']['name']).'</div>';

						$h .= '</div>';

					}

				$h .= '</div>';

				$h .= '<p class="color-muted">'.s("Chaque adhérent reçoit un e-mail qui l'invite à signer sa nouvelle souscription, sur les distributions qui restent au contrat.").'</p>';

				// Le bouton vient après les écartés : le rapport se lit en entier avant de créer, y compris
				// sous 767px où les deux tableaux s'empilent.
				$h .= $excluded;

				$h .= $form->submit(s("Envoyer les invitations"));

			$h .= $form->close();

		}

		return $h;

	}

	protected function getRenewProduct(\product\Product $eProductRenewed, \product\Product $eProductFrom): string {

		$h = encode($eProductRenewed['name']);

		if($eProductRenewed['id'] !== $eProductFrom['id']) {
			// `<s>` et non util-strikethrough : un nom de produit peut passer à la ligne, et le trait unique du
			// composant passerait entre les deux lignes.
			$h .= '<div class="color-muted"><s>'.encode($eProductFrom['name']).'</s></div>';
		}

		return $h;

	}

	protected function getRenewOrder(\Collection $cSubscriptionDistributionProduct): string {

		$h = '';

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
			$h .= '<div>'.encode($eSubscriptionDistributionProduct['product']['name']).'&nbsp;<span class="color-muted">×&nbsp;'.\util\TextUi::number($eSubscriptionDistributionProduct['number'], NULL).'</span></div>';
		}

		return $h;

	}

	/**
	 * Le suivi de la reconduction, sous la grille des adhérents : qui a repris, qui ne reprend pas,
	 * dont le brouillon attend la signature et depuis quand. Les adhérents de l'original qui n'ont encore rien
	 * sur cette copie (`cSubscriptionContinuationAwaited`) y sont aussi, et le producteur les invite
	 * d'ici. Les deux côtés le lisent, et seul le producteur relance ou réinvite qui a décliné,
	 * puisque c'est lui qui invite (`Contract::assertRenew()`). L'adhésion n'est lue que du
	 * collectif, qui la gère.
	 *
	 * La relance groupée ne s'annonce qu'à partir de deux brouillons à signer : pour une seule,
	 * le bouton de sa ligne fait le même geste.
	 */
	protected function getRenewed(Contract $eContract, string $side): string {

		$cSubscription = $eContract['cSubscriptionRenewed'];
		$cSubscriptionAwaited = $eContract['cSubscriptionContinuationAwaited'];

		if($cSubscription->empty() and $cSubscriptionAwaited->empty()) {
			return '';
		}

		$remind = ($side === Contract::PRODUCER and $eContract->assertRenew());

		$h = \main\DesignUi::getTitle('h3', s("Le contrat précédent"), ($remind and $eContract['renewalsAwaited'] >= 2) ? '<div><a data-ajax="/amap/contract:doRemindRenewals" post-id="'.$eContract['id'].'" class="btn btn-outline-primary">'.s("Relancer les {value} qui n'ont pas signé", $eContract['renewalsAwaited']).'</a></div>' : '', 'mt-2');

		$membership = $eContract['renewalMembership'];

		$class = 'util-table util-table-even amap-contract-renewed util-table-stack util-list-cards';

		if($membership) {
			$class .= ' amap-contract-renewed-membership';
		}

		$h .= '<div class="'.$class.'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div>'.s("Produit précédent").'</div>';
				if($membership) {
					$h .= '<div>'.s("Adhésion").'</div>';
				}
				$h .= '<div>'.s("Reconduction").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cSubscription as $eSubscription) {

				$eSubscriptionFrom = $eSubscription['renewedFrom'];

				$h .= '<div class="util-table-row">';

					// Le nom mène à la souscription comme dans la grille, où le brouillon n'est plus, et se
					// détache en gras des noms en texte, qu'aucun soulignement ne distingue : la couleur des liens
					// d'un thème d'AMAP peut être celle du texte. Une invitation déclinée n'a plus rien à signer :
					// son nom reste en texte.
					$name = encode($eSubscription['customer']->getName());

					if($eSubscription->getRenewedState() === Subscription::RENEWED_DECLINED) {
						$h .= '<div>'.$name.'</div>';
					} else {
						$url = match($side) {
							Contract::PRODUCER => SubscriptionUi::url($eContract['producer']['producer'], $eSubscription),
							Contract::AMAP => SubscriptionUi::urlCollective($eSubscription)
						};
						$h .= '<div><a href="'.$url.'"><b>'.$name.'</b></a></div>';
					}

					$h .= '<div>'.$this->getRenewedFormula($eSubscriptionFrom).'</div>';

					// Une adhésion qui ne couvre pas la saison se renouvelle en signant (`SubscriptionLib::sign()`).
					// Une souscription signée n'a plus d'invitation où la renouveler.
					if($membership) {
						$h .= '<div>';
							if($eSubscription['membershipCovered']) {
								$h .= '<span class="badge badge-success">'.s("Renouvelée").'</span>';
							} else if($eSubscription['status'] === Subscription::DRAFT) {
								$h .= s("À renouveler dans l'invitation");
							}
						$h .= '</div>';
					}

					$h .= '<div>'.$this->getRenewedState($eSubscription).'</div>';

					// Seul un geste prend la tête de la carte sous 768 px (`util-table-stack-action`) : un état
					// écrit à sa place se lit sous le rang, comme ses autres valeurs.
					if($remind and $eContract['renewalFull'] and ($eSubscription->assertRemindRenewal() or $eSubscription->assertReinviteRenewal())) {
						$h .= '<div><span class="color-muted">'.s("Contrat complet").'</span></div>';
					} else if($remind and $eSubscription->assertRemindRenewal() and $eSubscription->isInvitedToday() === FALSE) {
						$h .= '<div class="util-table-stack-action"><a data-ajax="/amap/subscription:doRemindRenewal" post-id="'.$eSubscription['id'].'" class="btn btn-sm btn-outline-primary">'.s("Relancer").'</a></div>';
					} else if($remind and $eSubscription->assertReinviteRenewal()) {
						$h .= '<div class="util-table-stack-action"><a data-ajax="/amap/subscription:doReinviteRenewal" post-id="'.$eSubscription['id'].'" class="btn btn-sm btn-outline-primary">'.s("Réinviter").'</a></div>';
					} else if($remind and $eSubscription->isRenewalOpen() and $eSubscription['customer']['email'] === NULL) {
						// Relancer et réinviter envoient un e-mail : sans adresse, la cellule dit pourquoi aucun
						// des deux ne s'offre.
						$h .= '<div><span class="color-muted">'.s("Sans adresse e-mail").'</span></div>';
					} else {
						$h .= '<div></div>';
					}

				$h .= '</div>';

			}

			// Rien encore sur la copie : la relance ouvre le panneau d'invitation sur l'original.
			foreach($cSubscriptionAwaited as $eSubscriptionFrom) {

				$h .= '<div class="util-table-row">';

					$h .= '<div>'.encode($eSubscriptionFrom['customer']->getName()).'</div>';
					$h .= '<div>'.$this->getRenewedFormula($eSubscriptionFrom).'</div>';

					if($membership) {
						$h .= '<div></div>';
					}

					$h .= '<div><span class="badge badge-info">'.s("Sans réponse").'</span></div>';

					$h .= '<div class="util-table-stack-action">';
						if($remind and $eContract['renewalFull'] === FALSE) {
							$h .= '<a href="'.self::urlRenew($eContract, $eContract['duplicatedFrom']).'" class="btn btn-sm btn-outline-primary">'.s("Relancer").'</a>';
						}
					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/** La formule de la saison passée, avec ses parts comme les écrit la grille des adhérents (`SubscriptionUi::getFormula()`). */
	protected function getRenewedFormula(Subscription $eSubscriptionFrom): string {

		if($eSubscriptionFrom['product']->empty()) {
			return s("Commande à chaque date");
		}

		$h = encode($eSubscriptionFrom['product']['name']);

		if($eSubscriptionFrom['parts'] > 1) {
			$h .= ', '.s("{value} parts", \util\TextUi::number($eSubscriptionFrom['parts'], NULL));
		}

		return $h;

	}

	protected function getRenewedState(Subscription $eSubscription): string {

		// Le brouillon garde le libellé et la teinte de son état dans la grille des adhérents, juste au-dessus
		[$draftLabel, $draftTint] = SubscriptionUi::getStatusTone(Subscription::DRAFT);

		return match($eSubscription->getRenewedState()) {
			Subscription::RENEWED_SIGNED => '<span class="badge badge-success">'.s("Reconduit").'</span><div class="util-annotation">'.s("le {value}", \util\DateUi::numeric($eSubscription['signedAt'], \util\DateUi::DATE)).'</div>',
			Subscription::RENEWED_DECLINED => '<span class="badge badge-neutral">'.s("Ne reprend pas").'</span><div class="util-annotation">'.s("le {value}", \util\DateUi::numeric($eSubscription['declinedAt'], \util\DateUi::DATE)).'</div>',
			Subscription::RENEWED_UNSIGNED => '<span class="badge '.$draftTint.' badge-dot">'.$draftLabel.'</span><div class="util-annotation">'.s("depuis le {value}", \util\DateUi::numeric($eSubscription['invitedAt'], \util\DateUi::DATE)).'</div>'
		};

	}

	/** Le titre de la troisième marche, `$name` étant le nom du contrat, encodé ou non selon où il s'écrit. */
	public static function getTunnelLinesTitle(Contract $eContract, string $name): string {

		return match($eContract['profile']) {
			Contract::SEASON_BASKET => s("Les produits de {value}", $name),
			Contract::ORDER_BY_DATE => s("Les produits de {value}", $name)
		};

	}

	/**
	 * L'onglet des lignes du contrat et le titre de son tableau : un panier de saison propose des
	 * formules, une commande par date des produits.
	 */
	public static function getProductsTitle(Contract $eContract): string {

		return match($eContract['profile']) {
			Contract::SEASON_BASKET => s("Produits"),
			Contract::ORDER_BY_DATE => s("Produits")
		};

	}

	/**
	 * Les `.tab-item` de la fiche, repliables : la vue les pose dans la bande d'une AMAP (`mainTabs`),
	 * et dans `getPageTabs()` sous le gabarit d'une ferme.
	 */
	public function getTabs(\structure\Structure $eStructureProducer, Contract $eContract, string $selected): string {

		$tabs = [
			['', s("Adhérents"), $eContract['subscriptions']],
		];

		// La liste n'a de sens que sur un contrat qui limite ses places. Elle reste lisible tant que
		// quelqu'un y attend, si le plafond est levé entre-temps.
		if($eContract['places'] !== NULL or $eContract['waitings'] > 0) {
			$tabs[] = ['attente', s("Liste d'attente"), $eContract['waitings']];
		}

		$tabs[] = ['distributions', s("Distributions"), $eContract['cDistribution']->count()];
		$tabs[] = ['produits', self::getProductsTitle($eContract), $eContract['cContractProduct']->count()];
		$tabs[] = ['reglages', s("Paramètres"), NULL];

		// Le bilan attend que l'archivage ait soldé le contrat (`BalanceLib::hasByContract()`).
		if($eContract['hasBalance']) {
			$tabs[] = ['bilan', s("Bilan"), NULL];
		}

		$h = '';

		foreach($tabs as [$tab, $label, $count]) {

			$h .= '<a href="'.self::urlContract($eStructureProducer, $eContract, $tab).'" class="tab-item '.($selected === $tab ? 'selected' : '').'">';
				$h .= '<span class="tab-item-name">'.$label.'</span>';
				// Un zéro appelle l'œil sur ce qui n'existe pas, et l'onglet ouvert le dit mieux
				// que son badge. Les Paramètres, qui ne comptent rien, passent `NULL`.
				if($count > 0) {
					$h .= ' '.\main\DesignUi::getCounter($count, 'solid');
				}
			$h .= '</a>';

		}

		return $h;

	}

	/**
	 * L'onglet Adhérents : la saison mois par mois, ou ce que l'état du contrat répond quand il n'y a
	 * aucun engagement.
	 *
	 * `$eStructure` est la structure dont l'écran porte l'adresse. Le bouton d'inscription et les
	 * souscriptions de la grille mènent aux écrans du même côté : ni le bureau ni le référent
	 * n'ouvrent ceux de la structure productrice.
	 */
	public function getSubscriptions(\structure\Structure $eStructure, Contract $eContract, string $side = Contract::PRODUCER): string {

		$enroll = $eContract->assertEnroll();

		// Les refus ne peuvent pas vivre dans `acceptPublish()`, pour la raison écrite au bouton du
		// titre : le bloc les pèse donc lui aussi, sinon il annoncerait un geste que
		// `ContractLib::publish()` refuse.
		$refusals = $eContract->getPublishRefusals();
		$publish = ($eContract->assertPublish() and $refusals === []);

		$compose = $eContract->assertCompose();

		if($eContract['cSubscription']->notEmpty()) {

			// Le titre ne compte pas les adhérents : l'onglet le fait (skill ui, « Une page à onglets
			// garde en titre le nom de sa rubrique »).
			$h = \main\DesignUi::getTitle('h2', s("Adhérents"), $enroll ? '<div>'.$this->getEnroll($eContract, $side, 'btn-outline-primary').'</div>' : '');

			$h .= $this->getPeriodMonths($eStructure, $eContract);

			return $h.$this->getPeriodGrid($eContract, $side).$this->getRenewed($eContract, $side);

		}

		$opened = (in_array($eContract['status'], [Contract::DRAFT, Contract::ARCHIVED], TRUE) === FALSE);

		// Les brouillons de reconduction attendent sous le bloc, dans le suivi, qui dit seul ce qui reste
		// à faire : le bloc constate que personne n'a signé, en util-block-empty, et ne garde que son bouton.
		if($opened and $eContract['renewalsUnsigned'] > 0) {

			$button = $enroll ? $this->getEnroll($eContract, $side, 'btn-primary') : '';

			return \main\DesignUi::getBlockEmpty(s("Aucun adhérent n'a encore signé ce contrat"), buttons: $button).$this->getSubscriptionsDates($eContract, $side).$this->getRenewed($eContract, $side);

		}

		// La liste des adhérents est vide : le bloc est util-block-empty, avec ou sans geste (décidé le
		// 2026-12-07). Le bouton suit le droit : un salarié de la ferme atteint cet onglet sans pouvoir
		// inscrire personne, la porte de page étant `canSelling()` quand le bouton demande `canManage()`.
		//
		// Le brouillon publiable ne porte pas de bouton : « Publier » est le geste plein de l'en-tête, et
		// un second bouton plein du même geste dans le corps ferait deux portes pour une seule action.
		// `ContractPublishTest` lie les deux : la phrase ne sort que si l'en-tête porte le bouton.
		//
		// Le bouton des dates vaut pour qui ne publie pas lui-même le brouillon, le bureau devant un
		// brouillon du producteur : il se garde par l'état du contrat, pas par `assertPublish()`.
		$held = ($eContract['status'] === Contract::DRAFT and $refusals !== [] and self::hasPublishRefusalHeld($eContract, $refusals[0]));

		$title = '';
		$text = '';
		$buttons = '';
		$after = '';

		if($eContract['status'] === Contract::DRAFT) {

			// Le producteur qui ne fait plus partie de l'AMAP vient seul dans la liste : rien ne reste à
			// ajouter au brouillon, et « Le producteur peut le publier » serait faux d'un côté comme de
			// l'autre.
			//
			// Pour les produits, mêmes mots qu'à la marche 5 du tunnel et qu'à l'onglet Produits, qui
			// rencontrent cet état au même moment. Le bouton ouvre le panneau d'ajout et non la marche du
			// tunnel, qui est celle d'une création : l'ajout ramène à l'onglet Produits de la fiche, où
			// se lit la ligne. Il se garde par la paire du panneau (`assertCompose()`), la fiche s'ouvrant
			// aussi à qui vend sans gérer.
			if($refusals === [Contract::PUBLISH_REFUSED_PRODUCER]) {

				$title = s("Aucun adhérent ne voit ce contrat");
				$after = \util\FormUi::info(self::getPublishRefusal($eContract, Contract::PUBLISH_REFUSED_PRODUCER));

			} else if(in_array(Contract::PUBLISH_REFUSED_PRODUCTS, $refusals, TRUE)) {

				$title = s("Ce contrat ne propose aucun produit");

				$text .= s("Un adhérent souscrit à un produit du contrat, il en faut donc au moins un pour le publier.");

				if($compose === FALSE and $side === Contract::PRODUCER) {
					$text .= ' '.s("Le producteur peut en ajouter un.");
				}

				if($compose) {
					$buttons = '<a href="'.ContractProductUi::urlCreate($eContract, $side).'" class="btn btn-primary">'.s("Ajouter un produit au contrat").'</a>';
				} else if($side === Contract::AMAP) {
					$buttons = self::getProductsAwaited($eContract);
				}

			} else if($refusals !== []) {

				$title = s("Vous ne pouvez pas encore publier ce contrat");
				$text = self::getPublishRefusal($eContract, $refusals[0], period: FALSE);

				if($held) {
					$buttons = self::getPublishRefusalButton($eContract, $refusals[0], $side);
				}

			} else {

				$title = s("Aucun adhérent ne voit ce contrat");

				// Le collectif ne touche pas aux produits, et sa publication part au producteur par
				// e-mail (`ContractLib::publish()`) : la phrase de la ferme lui dirait le contraire.
				if($side === Contract::AMAP) {
					if($publish) {
						$text .= s("Publiez-le pour ouvrir les souscriptions, le producteur en sera prévenu par e-mail.");
						$text .= ' '.s("Tant qu'il est en brouillon, vous pouvez modifier ses paramètres ou le supprimer.");
					} else {
						$text .= s("Le producteur peut le publier pour ouvrir les souscriptions.");
					}
				} else {
					$text .= ($publish
						? s("Publiez-le pour ouvrir les souscriptions.").' '.s("Tant qu'il est en brouillon, vous pouvez le modifier ou le supprimer.")
						: s("Le producteur peut le publier pour ouvrir les souscriptions, et le modifier ou le supprimer tant qu'il est en brouillon."));
				}

			}

		} else if($eContract['status'] === Contract::ARCHIVED) {
			$title = s("Ce contrat est archivé");
			$text = s("Personne ne peut rouvrir un contrat archivé.");
		} else {

			$title = s("Aucune souscription pour l'instant");

			$text .= ($enroll
				? s("Vous pouvez inscrire un adhérent qui n'a pas de compte.")
				: s("Le producteur peut inscrire un adhérent qui n'a pas de compte."));
			// Seule la copie d'un contrat s'annonce, à ceux qui avaient signé l'original, et la date ne
			// s'écrit qu'avec au moins un destinataire (`ContractLib::notifyContinuation()`).
			if($eContract['continuationEmailedAt'] !== NULL) {
				$text .= ' '.s("Les adhérents du contrat précédent qui ont un compte ont reçu un e-mail qui annonce ce contrat.");
			} else if($eContract['duplicatedFrom']->notEmpty()) {
				$text .= ' '.s("Aucun adhérent du contrat précédent n'a reçu d'e-mail qui annonce ce contrat.");
			} else {
				$text .= ' '.s("Aucun e-mail n'annonce son ouverture aux adhérents, pensez à les prévenir.");
			}

			if($enroll) {
				$buttons = $this->getEnroll($eContract, $side, 'btn-primary');
			}

		}

		$h = \main\DesignUi::getBlockEmpty($title, $text, $buttons, after: $after);

		// Une invitation déclinée sort de la grille : le suivi reste lisible sous le bloc quand tous ont
		// décliné, c'est là que le producteur les réinvite.
		if($opened) {
			$h .= $this->getRenewed($eContract, $side);
		}

		return $h;

	}

	/**
	 * Les dates de la saison sous le bloc vide de l'onglet Adhérents, que la grille aurait portées en
	 * colonnes : le calendrier et la liste du téléphone de l'onglet Distributions
	 * (`SubscriptionDistributionLib::fillPeriodDates()`). La liste part de la prochaine date, aucun
	 * onglet de date ne la précédant ici.
	 */
	protected function getSubscriptionsDates(Contract $eContract, string $side): string {

		if($eContract['cDistributionSeason']->empty()) {
			return '';
		}

		\Asset::css('amap', 'distribution.css');

		return self::getDistributionsCalendar($eContract['producer'], $eContract, $side).self::getDistributionsList($eContract['producer'], $eContract, $side, s("Distributions à venir"), '');

	}

	/**
	 * Ce que le collectif lit à la place du bouton « Ajouter un produit au contrat », que seul le
	 * producteur passe : la ferme qui pose les produits, nommée par sa pastille comme dans la liste
	 * des producteurs.
	 */
	public static function getProductsAwaited(Contract $eContract): string {

		$eStructureProducer = $eContract['producer']['producer'];

		$h = '<div class="amap-products-awaited">';
			$h .= ProducerUi::getLogo($eStructureProducer);
			$h .= '<span>'.s("{value} ajoute les produits", '<b>'.encode($eStructureProducer['name']).'</b>').'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La porte vers l'écran d'inscription. Le verdict est celui de `Contract::assertEnroll()`, que
	 * l'onglet pose une fois : il décide aussi de la couleur du bloc vide et de la phrase qui
	 * l'accompagne, et les trois questions n'en font qu'une.
	 *
	 * Le droit vient de `Contract::canEnroll()` : le producteur qui gère, le bureau du collectif, ou
	 * le référent que ce producteur a désigné (R-62). Chacun inscrit depuis le côté où il regarde le
	 * contrat, et celui qui a deux rôles trouve sur chaque écran l'entrée de cet écran.
	 *
	 * La couleur voyage en argument parce que les deux emplacements ne la veulent pas pareille : à
	 * droite d'un `util-title`, un bouton se pose en `btn-outline-primary`, et seul le bloc d'appel
	 * porte le plein.
	 */
	protected function getEnroll(Contract $eContract, string $side, string $class): string {

		$url = match($side) {
			Contract::PRODUCER => SubscriptionUi::urlEnroll($eContract['producer']['producer'], $eContract),
			Contract::AMAP => SubscriptionUi::urlEnrollCollective($eContract)
		};

		return '<a href="'.$url.'" class="btn '.$class.'">'.\Asset::icon('person-plus').' '.s("Inscrire un adhérent").'</a>';

	}

	/**
	 * La frise des mois de la saison, celle du cahier de caisse (`accounting/cash/ui/Cash.u.php`,
	 * `getMonth()`) : l'état en couleur, et en valeur les paniers du mois, ou son montant à l'euro pour
	 * une commande par date, dont les produits ne s'additionnent pas. Un mois sans date est un
	 * `span` à tiret en `util-timeline-none`, il n'y a rien à y ouvrir ; un mois à venir garde ses
	 * paniers à la couleur du texte (`util-timeline-upcoming`), c'est une donnée et non une case vide.
	 * Les liens gardent la structure de l'écran, pour que le collectif reste chez lui.
	 */
	protected function getPeriodMonths(\structure\Structure $eStructure, Contract $eContract): string {

		$h = '<div class="util-timeline mb-2">';

			foreach($eContract['periodMonths'] as $month => $monthData) {

				$name = mb_ucfirst(\util\DateUi::getMonthName((int)substr($month, 5, 2), type: 'short'));
				$selected = ($month === $eContract['seasonMonth']) ? ' util-timeline-selected' : '';

				if($monthData === NULL) {
					$h .= '<span class="util-timeline-month util-timeline-none'.$selected.'"><small>'.$name.'</small><b>–</b></span>';
					continue;
				}

				$state = match($monthData['state']) {
					SubscriptionDistributionLib::MONTH_DONE => 'util-timeline-done',
					SubscriptionDistributionLib::MONTH_TODO => 'util-timeline-todo',
					SubscriptionDistributionLib::MONTH_FUTURE => 'util-timeline-upcoming'
				};

				$h .= '<a href="'.self::urlContract($eStructure, $eContract).'?month='.$month.'" class="util-timeline-month '.$state.$selected.'">';
					$h .= '<small>'.$name.'</small>';
					$h .= '<b>'.match($eContract['profile']) {
						Contract::SEASON_BASKET => \util\TextUi::number($monthData['baskets'], NULL),
						Contract::ORDER_BY_DATE => \util\TextUi::money($monthData['amount'], precision: 0)
					}.'</b>';
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le mois choisi en grille : une rangée par souscription, une colonne par date du mois.
	 *
	 * Une date prise porte une coche, ou la quantité quand elle n'est pas 1, report reçu compris ; une
	 * absence porte l'icône des absences de la fiche adhérent, atténuée. Un brouillon n'engage rien et
	 * ne coche donc rien, son badge dit pourquoi. La date qui vient remplit sa pastille.
	 *
	 * Le montant d'une rangée est ce que le mois facture à l'adhérent
	 * (`SubscriptionDistributionLib::fillSubscriptionsMonth()`). La grille n'a pas de pied : les
	 * paniers et le montant de chaque date sont à l'onglet Distributions.
	 *
	 * À partir de 768 px, les colonnes défilent dans `util-overflow` et la première reste en vue
	 * (`util-table-sticky-column`). Leur nombre passe par `--amap-dates`, que `contract.css` lit. En
	 * dessous, `util-table-dates` en fait des rangs, chaque date lisant son jour sur `data-label`.
	 *
	 * Un contrat servi à plusieurs points donne au point sa colonne à partir de 768 px
	 * (`amap-contract-period-points`). En dessous, elle ferait sortir les dates et le montant de
	 * l'écran, et le point reste dans l'annotation sous le nom.
	 *
	 * Chaque rangée finit par la roue des gestes de la souscription (`SubscriptionUi::getLineGestures()`),
	 * les mêmes que ceux de sa fiche, gardés par les mêmes droits. Au téléphone, `util-list-cards` fait
	 * de chaque rangée une carte, la roue s'efface et trois de ces gestes passent dans le plateau du
	 * glissé (`SubscriptionUi::getLineSwipe()`).
	 */
	protected function getPeriodGrid(Contract $eContract, string $side): string {

		$eStructureProducer = $eContract['producer']['producer'];
		$cDistribution = $eContract['cDistributionMonth'];
		$distributions = $cDistribution->count();

		$products = ($eContract['cContractProduct']->count() > 1);
		$points = ($eContract['pointsServed'] > 1);

		$h = '<div class="util-overflow">';
			$h .= '<div class="util-table util-table-even util-table-sticky-column util-table-dates util-list-cards amap-contract-period'.($distributions === 0 ? ' amap-contract-period-undated' : '').($points ? ' amap-contract-period-points' : '').'" style="--amap-dates: '.$distributions.'">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Adhérent").'</div>';
					if($points) {
						$h .= '<div class="hide-sm-down">'.s("Point de retrait").'</div>';
					}
					foreach($cDistribution as $eDistribution) {
						$h .= '<div class="text-center">'.\util\DateUi::calendar($eDistribution['shopDate']['deliveryDate'], ($eContract['eDistributionNext']->notEmpty() and $eDistribution['id'] === $eContract['eDistributionNext']['id'])).'</div>';
					}
					$h .= '<div class="text-end">'.s("Montant (€)").'</div>';
					$h .= '<div class="util-table-edge-end hide-sm-down"></div>';
				$h .= '</div>';

				$sideSubscription = match($side) {
					Contract::PRODUCER => Subscription::PRODUCER,
					Contract::AMAP => Subscription::AMAP
				};

				foreach($eContract['cSubscription'] as $eSubscription) {

					$gestures = SubscriptionUi::getLineGestures($eSubscription, $sideSubscription);

					// Une commande par date n'a pas de formule : ce qu'elle prend à chaque date est dans
					// sa cellule.
					$formula = (
						$eContract['profile'] === Contract::SEASON_BASKET and
						($products or $eSubscription['parts'] !== 1.0)
					) ? SubscriptionUi::getFormula($eSubscription) : '';

					$point = $points ? encode($eSubscription['shopPoint']['name']) : '';

					// Le point de l'annotation et sa séparation partent ensemble au-dessus de 767 px,
					// où la colonne Point de retrait le dit : un « · » resterait sinon seul après la formule.
					if($points) {
						$details = ($formula === '')
							? '<div class="util-annotation hide-md-up">'.$point.'</div>'
							: '<div class="util-annotation">'.$formula.'<span class="hide-md-up"> · '.$point.'</span></div>';
					} else {
						$details = ($formula === '') ? '' : '<div class="util-annotation">'.$formula.'</div>';
					}

					$h .= '<div class="util-table-row">';

						$h .= '<div>';
							$name = '<b>'.encode($eSubscription['customer']->getName()).'</b>';
							$url = match($side) {
								Contract::PRODUCER => SubscriptionUi::url($eStructureProducer, $eSubscription),
								Contract::AMAP => SubscriptionUi::urlCollective($eSubscription)
							};
							$h .= '<a href="'.$url.'" class="util-link-cover">'.$name.'</a>';
							if($eSubscription['customerSecond']->notEmpty()) {
								$h .= '<div class="util-annotation">'.s("avec {value}", encode($eSubscription['customerSecond']->getName())).'</div>';
							}
							if($eSubscription['joinedAt'] !== NULL) {
								$h .= '<div class="util-annotation">'.s("depuis le {value}", \util\DateUi::textual($eSubscription['joinedAt'], $eContract['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH)).'</div>';
							}
							$h .= $details;
							if(
								$eSubscription['status'] !== Subscription::SIGNED or
								$eSubscription['eSubscriptionRequestCancelWaiting']->notEmpty()
							) {
								$h .= '<div>'.SubscriptionUi::getStatusBadge($eSubscription).'</div>';
							}
							// Un brouillon qui prend plus de places qu'il n'en reste ne se signe pas
							// (`Subscription::acceptSignPlaces()`) : seuls le producteur et le bureau peuvent
							// ramener sa formule, et c'est ici qu'ils le voient.
							if($eSubscription['status'] === Subscription::DRAFT and $eSubscription->acceptSignPlaces() === FALSE) {
								$h .= '<div class="util-annotation color-danger">'.SubscriptionUi::getSignPlacesShort($eSubscription).'</div>';
							}
						$h .= '</div>';

						if($points) {
							$h .= '<div class="hide-sm-down">'.$point.'</div>';
						}

						foreach($cDistribution as $eDistribution) {
							$h .= self::getPeriodCell($eSubscription, $eDistribution, $eDistribution->is($eContract['eDistributionNext']));
						}

						$h .= '<div class="text-end util-table-dates-amount" data-unit="€">'.(($eSubscription['amountMonthShown'] === NULL) ? '' : \util\TextUi::number($eSubscription['amountMonthShown'], 2)).'</div>';
						$h .= '<div class="util-table-dates-arrow">'.\Asset::icon('chevron-right').'</div>';

						// La roue du bureau, que le plateau du glissé remplace au téléphone (skill ui, règle 6).
						$h .= '<div class="text-end util-table-edge-end hide-sm-down">'.SubscriptionUi::getLineGear($gestures).'</div>';
						$h .= SubscriptionUi::getLineSwipe($gestures);

					$h .= '</div>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected static function getPeriodCell(Subscription $eSubscription, Distribution $eDistribution, bool $next): string {

		if($eSubscription->isEngaged() === FALSE) {
			return '<div></div>';
		}

		$eSubscriptionDistribution = $eSubscription['cSubscriptionDistribution']->get($eDistribution['id'], new SubscriptionDistribution());
		$received = $eSubscription['received'][$eDistribution['id']];

		// Un panier déduit n'est servi ni à sa date ni à celle qui devait l'accueillir : sa case est
		// celle d'une absence.
		$absent = ($eSubscriptionDistribution->notEmpty() and in_array($eSubscriptionDistribution['status'], [SubscriptionDistribution::ABSENT, SubscriptionDistribution::DEDUCTED], TRUE));
		$kept = ($eSubscriptionDistribution->notEmpty() and $eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT);

		$quantity = ($kept ? $eSubscriptionDistribution['quantity'] : 0.0) + $received;

		if($quantity > 0) {
			$content = ($received > 0 or (float)$quantity !== 1.0) ? '<b>'.\util\TextUi::number($quantity, NULL).'</b>' : \Asset::icon('check2');
		} else if($absent) {
			$content = '<span class="color-muted">'.\Asset::icon('calendar-x').'</span>';
		} else {
			$content = '';
		}

		$day = (int)substr($eDistribution['shopDate']['deliveryDate'], 8, 2);

		return '<div class="text-center'.($next ? ' util-table-dates-next' : '').'" data-label="'.$day.'">'.$content.'</div>';

	}

	/* ------------------------------------------------------------------ l'onglet Distributions */

	/**
	 * L'onglet Distributions : le calendrier de la saison, puis les dates à venir. L'onglet compte les
	 * distributions et les montre d'abord, quand l'écran des distributions du producteur
	 * (`DistributionUi::getHeld()`) met en tête la date de la semaine (arbitrage de
	 * calendrier-contrat, 18/10). Au téléphone, une liste remplace le calendrier.
	 * Ce que chaque bloc range se prépare dans `SubscriptionDistributionLib::fillPeriodCalendar()`.
	 *
	 * Chez le producteur, les dates à venir sont des onglets, comme sur l'écran des distributions du
	 * bureau (`DistributionUi::getComing()`) : la date ouverte, puis les `DistributionLib::COMING` qui la
	 * suivent, chacune avec sa fiche bornée au contrat quand elle s'ouvre (`getDistributionsComing()`).
	 * Un jour ouvre sa date en rouvrant l'onglet sur elle (`urlDistributionDate()`), et le jour de la
	 * date ouverte porte l'anneau du jour que la page montre. Côté collectif, les `DistributionLib::COMING`
	 * prochaines dates sont en liste, et chaque jour mène à la feuille de sa distribution
	 * (`DistributionUi::getSheetOpen()`) : la fiche lit les ventes de la structure productrice, que le
	 * collectif n'ouvre pas.
	 *
	 * Une date que le contrat a perdue garde son jour en contour, comme une date annulée au calendrier
	 * du bureau, et sa ligne barrée dit qui l'a retirée (`getSalesWithdrawn()`), son onglet barré chez
	 * le producteur : le calendrier n'a pas de légende. Une date sans fiche, sous le calendrier
	 * (`getDistributionItem()`), dit aussi ses absents et ses reports reçus ; au téléphone, la liste
	 * les porte déjà.
	 *
	 * Aucun geste de date ici : déplacer ou annuler une distribution revient au bureau de l'AMAP
	 * (`Distribution::canWrite()`), et créer les ventes se fait sur la fiche.
	 */
	public function getDistributions(Producer $eProducer, Contract $eContract, string $side = Contract::PRODUCER): string {

		if($eContract->hasPeriod() === FALSE) {
			return self::getPeriodEmpty($side);
		}

		if($eContract['cDistribution']->empty()) {
			return self::getHeldEmpty($eContract['producer'], $side);
		}

		\Asset::css('amap', 'distribution.css');

		$h = self::getDistributionsCalendar($eProducer, $eContract, $side);

		if($side === Contract::PRODUCER) {

			$h .= self::getDistributionsComing($eProducer, $eContract);

		} else if($eContract['cDistributionComing']->notEmpty()) {

			$items = '';

			foreach($eContract['cDistributionComing'] as $eDistribution) {
				$items .= self::getDistributionItem($eProducer, $eContract, $side, $eDistribution);
			}

			$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', 'plain', class: 'hide-xs-down mb-4');

		}

		// L'état des ventes ne se dit qu'une fois, en tête de la liste du téléphone : d'une date à la
		// suivante, il ne change que de jour.
		$title = $eContract['nextHeld'] ? s("Distributions suivantes") : s("Distributions à venir");
		$sales = $eContract['eDistributionSales']->empty() ? '' : self::getSalesState($eContract['eDistributionSales']);

		$h .= self::getDistributionsList($eProducer, $eContract, $side, $title, $sales);

		return $h;

	}

	protected static function getDistributionsCalendar(Producer $eProducer, Contract $eContract, string $side): string {

		$h = '<div class="hide-xs-down">';
			$h .= '<h3>'.s("Calendrier du contrat").'</h3>';
			$h .= \main\DesignUi::getCalendarSheets($eContract['calendar'], fn(int $day, Distribution $eDistribution) => self::getDistributionDay($eProducer, $eContract, $side, $eDistribution), spaced: TRUE);
		$h .= '</div>';

		return $h;

	}

	/** Au téléphone, un jour du calendrier ne fait pas la largeur d'un doigt : les dates à venir s'y lisent en liste. */
	protected static function getDistributionsList(Producer $eProducer, Contract $eContract, string $side, string $title, string $sales): string {

		if($eContract['cDistributionFollowing']->empty()) {
			return '';
		}

		$rows = '';

		foreach($eContract['cDistributionFollowing'] as $eDistribution) {
			$rows .= self::getDistributionRow($eProducer, $eContract, $side, $eDistribution);
		}

		$h = '<div class="hide-sm-up">';
			$h .= DistributionUi::getDeckGroup($title, $sales, $eContract['cDistributionFollowing']->count(), $rows, TRUE);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les dates à venir chez le producteur, en onglets : la date ouverte, puis les
	 * `DistributionLib::COMING` qui la suivent. Le panneau d'une date qui s'ouvre porte sa fiche, celui
	 * d'une autre sa ligne, jour et ce qui le distingue. Au téléphone, seul paraît le panneau ouvert,
	 * et seulement s'il porte une fiche : sa ligne redirait la première de la liste qui suit.
	 */
	protected static function getDistributionsComing(Producer $eProducer, Contract $eContract): string {

		$cDistribution = new \Collection();

		if($eContract['eDistributionHeld']->notEmpty()) {
			$cDistribution[] = $eContract['cDistributionSeason'][$eContract['eDistributionHeld']['id']];
		}

		$cDistribution->appendCollection($eContract['cDistributionComing']);

		if($cDistribution->empty()) {
			return '';
		}

		$tabs = '';
		$panels = '';
		$selected = TRUE;

		foreach($cDistribution as $eDistribution) {

			if($eContract['cDistributionDeck']->offsetExists($eDistribution['id'])) {
				$content = new DistributionUi()->getHeldDeck($eProducer, $eContract['cDistributionDeck'][$eDistribution['id']], $eContract);
			} else {
				$content = \main\DesignUi::getRecord('<ul class="util-record-list">'.self::getDistributionItem($eProducer, $eContract, Contract::PRODUCER, $eDistribution).'</ul>', 'plain', class: 'hide-xs-down');
			}

			$tabs .= DistributionUi::getComingTab($eDistribution, $selected, $eDistribution['withdrawn']);
			$panels .= DistributionUi::getComingPanel($eDistribution, $selected, $content);

			$selected = FALSE;

		}

		return '<div id="'.self::getDistributionsComingId().'">'.DistributionUi::getComing($tabs, $panels, FALSE).'</div>';

	}

	/** Le bloc des onglets, où mène l'adresse d'un jour : le calendrier le précède. */
	protected static function getDistributionsComingId(): string {
		return 'amap-contract-coming';
	}

	/**
	 * L'onglet Distributions rouvert sur une date, que les onglets prennent pour première
	 * (`SubscriptionDistributionLib::fillPeriodCalendar()`), et mené à eux.
	 */
	public static function urlDistributionDate(Producer $eProducer, Contract $eContract, Distribution $eDistribution): string {
		return self::urlContract($eProducer['producer'], $eContract, 'distributions').'?date='.$eDistribution['id'].'#'.self::getDistributionsComingId();
	}

	/**
	 * Ce qu'ouvre un jour de l'onglet, au calendrier, en liste ou au téléphone : chez le producteur,
	 * l'onglet rouvert sur sa date quand elle a une fiche ; côté collectif, la feuille de la
	 * distribution, sous le droit de sa page. `NULL` quand le jour ne s'ouvre pas.
	 */
	protected static function getDistributionOpen(Producer $eProducer, Contract $eContract, string $side, Distribution $eDistribution): ?array {

		return match($side) {
			Contract::PRODUCER => $eDistribution['heldDeck'] ? ['href' => self::urlDistributionDate($eProducer, $eContract, $eDistribution)] : NULL,
			Contract::AMAP => DistributionUi::getSheetOpen($eProducer, $eDistribution)
		};

	}

	protected static function getDistributionDay(Producer $eProducer, Contract $eContract, string $side, Distribution $eDistribution): ?array {

		if($eDistribution->empty()) {
			return NULL;
		}

		return [
			'state' => $eDistribution['withdrawn'] ? 'out' : 'held',
			'selected' => $eDistribution['selected'],
			'attributes' => self::getDistributionOpen($eProducer, $eContract, $side, $eDistribution) ?? []
		];

	}

	/**
	 * Le jour d'une date et ce qui le distingue, que la ligne du téléphone (`getDistributionRow()`) et
	 * l'item sous le calendrier (`getDistributionItem()`) disent de même : ses absents et ses reports
	 * reçus, ou pour une date perdue, barrée, ce qui l'a retirée.
	 */
	protected static function getDistributionParts(Contract $eContract, Distribution $eDistribution): array {

		$title = DistributionUi::getDistributionTitle($eDistribution);

		if($eDistribution['withdrawn']) {
			return ['<span class="util-strikethrough">'.$title.'</span>', self::getSalesWithdrawn($eContract, $eDistribution)];
		}

		$moved = DistributionUi::getMovedBadge($eDistribution);

		return [$title.($moved === '' ? '' : ' '.$moved), self::getDistributionExceptions($eContract, $eDistribution)];

	}

	/**
	 * Une date sous le calendrier, en item : le jour en libellé, qui s'ouvre comme son jour au
	 * calendrier, et ce qui le distingue en valeur.
	 */
	protected static function getDistributionItem(Producer $eProducer, Contract $eContract, string $side, Distribution $eDistribution): string {

		[$day, $more] = self::getDistributionParts($eContract, $eDistribution);

		$open = self::getDistributionOpen($eProducer, $eContract, $side, $eDistribution);

		if($open !== NULL) {
			$day = '<a '.attrs($open).'>'.$day.'</a>';
		}

		return \main\DesignUi::getRecordItem($day, $more);

	}

	/**
	 * La ligne d'une date au téléphone, sur le modèle de celle du bureau (`DistributionUi::getRowName()`).
	 */
	protected static function getDistributionRow(Producer $eProducer, Contract $eContract, string $side, Distribution $eDistribution): string {

		[$day, $more] = self::getDistributionParts($eContract, $eDistribution);

		$name = '<span class="util-deck-row-name"><span class="amap-row-split"><span>'.$day.'</span><span>'.$more.'</span></span></span>';

		$open = self::getDistributionOpen($eProducer, $eContract, $side, $eDistribution);

		if($open === NULL) {
			return '<div class="util-deck-row">'.$name.'</div>';
		}

		$h = '<a '.attrs($open).' class="util-deck-row">';
			$h .= $name;
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Ce qui distingue une date à venir : ses absents et ses reports reçus, qui comptent des
	 * adhérents (`SubscriptionDistributionLib::fillPeriod()`). Une commande par date n'en a jamais.
	 */
	protected static function getDistributionExceptions(Contract $eContract, Distribution $eDistribution): string {

		$absents = $eContract['absents'][$eDistribution['id']];
		$postponed = $eContract['postponed'][$eDistribution['id']];

		$h = '';

		if($absents > 0) {
			$h .= ' <span class="badge badge-info">'.p("{value} absent", "{value} absents", $absents).'</span>';
		}

		if($postponed > 0) {
			$h .= ' <span class="badge badge-info">'.p("{value} report reçu", "{value} reports reçus", $postponed).'</span>';
		}

		return $h;

	}

	/**
	 * Ce qu'une date perdue dit à la place de ses absents : qui l'a retirée, et ce qu'elle a retiré aux
	 * souscriptions (`SubscriptionDistributionLib::fillPeriodWithdrawn()`).
	 */
	protected static function getSalesWithdrawn(Contract $eContract, Distribution $eDistribution): string {

		$h = '<span class="badge badge-canceled badge-dot">'.DistributionUi::getWithdrawnBy($eDistribution, TRUE).'</span>';

		if($eDistribution['basketsWithdrawn'] > 0) {

			$h .= ' <span class="color-muted">'.match($eContract['profile']) {
				Contract::SEASON_BASKET => p("{value} livraison déduite", "{value} livraisons déduites", $eDistribution['basketsWithdrawn'], ['value' => \util\TextUi::number($eDistribution['basketsWithdrawn'], NULL)]),
				Contract::ORDER_BY_DATE => p("{value} commande déduite", "{value} commandes déduites", $eDistribution['basketsWithdrawn'])
			}.'</span>';

		}

		return $h;

	}

	/**
	 * L'état des ventes d'une date (`SaleLib::fillSalesStates()`), aux teintes des états d'une vente :
	 * livrée, confirmée, brouillon.
	 */
	protected static function getSalesState(Distribution $eDistribution): string {

		if($eDistribution['salesState'] === NULL) {
			return '';
		}

		[$label, $class] = match($eDistribution['salesState']) {
			SaleLib::SALES_DELIVERED => [s("Livrées"), 'badge-delivered'],
			SaleLib::SALES_CREATED => [s("Créées"), 'badge-confirmed'],
			SaleLib::SALES_DUE => [s("À créer"), 'badge-draft'],
			SaleLib::SALES_SCHEDULED => [s("À créer à partir du {value}", \util\DateUi::textual($eDistribution['salesDueAt'], $eDistribution['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH)), 'badge-draft']
		};

		return '<span class="badge '.$class.' badge-dot">'.$label.'</span>';

	}

	/**
	 * Le jour de la semaine commun à toutes les distributions tenues, ou `NULL` dès que deux d'entre
	 * elles ne tombent pas le même jour. Une collection vide n'a pas de jour commun à annoncer.
	 */
	protected static function getHeldWeekday(\Collection $cDistribution): ?int {

		$weekday = NULL;

		foreach($cDistribution as $eDistribution) {

			$day = (int)date('N', strtotime($eDistribution['shopDate']['deliveryDate']));

			if($weekday === NULL) {
				$weekday = $day;
			} else if($weekday !== $day) {
				return NULL;
			}

		}

		return $weekday;

	}

	/**
	 * Le calendrier de la marche « La période » (`ContractLib::getHeldCalendar()`), celui de « Choisir
	 * les dates » (`DistributionUi::getHolderCalendar()`), sous l'identifiant que le rejeu remplace : la
	 * marche et sa réponse rendent le même bloc.
	 *
	 * Chaque date montrée poste son id dans `distributionsShown`, cochée ou non : seules les dates
	 * montrées changent d'état à l'envoi (`ContractExclusionLib::prepareByInput()`).
	 */
	public function getTunnelCalendar(array $calendar, string $side): string {

		$form = new \util\FormUi();

		$h = '<div id="amap-contract-held-calendar">';

			if($calendar['months'] === []) {

				$h .= \main\DesignUi::getBlockEmpty(s("Aucune distribution dans cette période"), match($side) {
					Contract::PRODUCER => s("La dernière distribution que vous livrez a lieu le {date}.", ['date' => \util\DateUi::textual($calendar['last'], \util\DateUi::DATE)]),
					Contract::AMAP => s("La dernière distribution que le producteur livre a lieu le {date}.", ['date' => \util\DateUi::textual($calendar['last'], \util\DateUi::DATE)])
				});

			} else {

				foreach($calendar['months'] as $distributions) {

					foreach(array_keys($distributions) as $distribution) {
						$h .= $form->hidden('distributionsShown[]', $distribution);
					}

				}

				$h .= new DistributionUi()->getHolderCalendar($calendar);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'onglet Distributions d'un brouillon ouvert sans période : rien n'y est encore à montrer, et le
	 * bloc dit quand la période se choisira, du côté de qui lit.
	 */
	protected static function getPeriodEmpty(string $side): string {

		return \main\DesignUi::getBlockEmpty(s("La période de ce contrat n'est pas encore choisie"), match($side) {
			Contract::PRODUCER => s("Vous la choisirez parmi les distributions que vous livrez, une fois vos dates posées."),
			Contract::AMAP => s("Elle se choisira sur les distributions que le producteur livre, une fois ses dates posées.")
		});

	}

	/**
	 * Le bloc d'un contrat dont la période ne porte aucune distribution tenue, sur son onglet
	 * Distributions, où rien d'autre ne dit pourquoi la grille est vide.
	 *
	 * Le geste ouvre le panneau des dates du producteur, à qui peut les choisir
	 * (`Producer::canUpdateDates()`) : le producteur qui gère sa structure et le bureau de l'AMAP.
	 * Sans geste, le bloc n'annonce plus rien à faire.
	 */
	protected static function getHeldEmpty(Producer $eProducer, string $side): string {

		$designate = $eProducer->assertUpdateDates();

		if($side === Contract::PRODUCER) {
			$title = s("Vous ne livrez aucune distribution sur cette période");
			$text = s("Les distributions que vous livrez valent pour tous vos contrats, et aucune ne tombe entre les deux dates de ce contrat.");
		} else {
			$title = s("Le producteur ne livre aucune distribution sur cette période");
			$text = s("Les distributions que le producteur livre valent pour tous ses contrats, et aucune ne tombe entre les deux dates de ce contrat.");
		}

		$buttons = $designate ? self::getHeldButton($eProducer, $side) : '';

		return \main\DesignUi::getBlockEmpty($title, $text, $buttons, cta: $designate);

	}

	/**
	 * Côté ferme, le panneau des dates, qui recharge l'onglet (`origin=tunnel`) ; côté collectif, le
	 * bloc de la fiche du producteur où le bureau les choisit pour lui.
	 */
	protected static function getHeldButton(Producer $eProducer, string $side): string {

		return match($side) {
			Contract::PRODUCER => '<a href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin=tunnel" class="btn btn-primary">'.\Asset::icon('calendar-check').' '.s("Choisir mes dates").'</a>',
			Contract::AMAP => '<a href="'.ProducerUi::urlSheet($eProducer).'#'.DistributionUi::getHeldBlockId($eProducer).'" class="btn btn-primary">'.\Asset::icon('calendar-week').' '.s("Choisir les dates de ce producteur").'</a>'
		};

	}

	/* ------------------------------------------------------------------ l'onglet Liste d'attente */

	/**
	 * Les adhérents qui attendent une place, dans l'ordre où ils sont inscrits, chacun avec son rang.
	 * Le producteur et le collectif lisent la même liste, et « Proposer la place » ne paraît qu'à qui
	 * peut la proposer, tant qu'une place est libre : le bureau choisit à qui, dans l'ordre ou non, et
	 * le rang laisse voir qu'il a choisi un autre que le premier. Une place proposée dit son échéance à
	 * la place de la porte.
	 */
	public function getWaitings(Contract $eContract, \Collection $cContractWaiting): string {

		if($cContractWaiting->empty()) {

			return \main\DesignUi::getBlockEmpty(
				s("Personne n'attend de place sur ce contrat"),
				s("Quand le contrat est complet, les adhérents peuvent rejoindre sa liste d'attente.")
			);

		}

		// Sous 768 px, le tableau se lit en cartes (`util-table-stack`) : à 360 px, l'échéance d'une place
		// proposée couvrait la date d'inscription sur trois colonnes.
		$h = '<div class="util-table util-table-even util-table-middle amap-contract-waitings util-table-stack util-list-cards">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Rang").'</div>';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div>'.s("Inscrit le").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cContractWaiting as $eContractWaiting) {

				$h .= '<div class="util-table-row">';
					$h .= '<div data-label="'.s("Rang").'">'.ContractWaitingUi::getRank($eContractWaiting).'</div>';
					$h .= '<div>'.encode($eContractWaiting['customer']->getName()).'</div>';
					$h .= '<div data-label="'.s("Inscrit le").'">'.\util\DateUi::numeric($eContractWaiting['listedAt'], \util\DateUi::DATE).'</div>';
					// Seul un geste prend la tête de la carte sous 768 px (`util-table-stack-action`) : l'échéance
					// d'une place proposée se lit sous le rang, comme ses autres valeurs.
					if($eContractWaiting->isOfferRunning()) {
						$h .= '<div class="text-end">';
							$h .= '<span class="util-annotation">';
								$h .= s("Place proposée jusqu'au {date}", ['date' => ContractWaitingUi::getOfferedUntil($eContractWaiting)]);
								if($eContractWaiting['placeFreeFrom'] !== NULL) {
									$h .= ', '.s("libre à partir du {date}", ['date' => ContractWaitingUi::getDay($eContractWaiting['placeFreeFrom'])]);
								}
							$h .= '</span>';
						$h .= '</div>';
					} else if($eContractWaiting->assertOffer()) {
						$confirm = ($eContract['placeFreeFrom'] === NULL)
							? s("Proposer la place à {value} ? Un e-mail l'en prévient, et la place lui reste réservée {days} jours, le temps de souscrire.", ['value' => encode($eContractWaiting['customer']->getName()), 'days' => ContractWaiting::OFFER_DAYS])
							: s("Proposer à {value} la place libre à partir du {date} ? Un e-mail l'en prévient, et la place lui reste réservée {days} jours, le temps de souscrire.", ['value' => encode($eContractWaiting['customer']->getName()), 'date' => ContractWaitingUi::getDay($eContract['placeFreeFrom']), 'days' => ContractWaiting::OFFER_DAYS]);
						$h .= '<div class="text-end util-table-stack-action"><a data-ajax="/amap/contractWaiting:doOffer" post-id="'.$eContractWaiting['id'].'" data-confirm="'.$confirm.'" class="btn btn-sm btn-outline-primary">'.s("Proposer la place").'</a></div>';
					} else {
						$h .= '<div></div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/* ------------------------------------------------------------------ l'onglet Paramètres */

	/**
	 * Les réglages du contrat : ce que l'AMAP tient pour toute la ferme en tête, en lecture, puis un
	 * seul formulaire et un seul « Enregistrer ».
	 *
	 * Il y avait cinq formulaires, un par rubrique, parce que deux formulaires sur une page ne peuvent
	 * pas se répondre par un `ReloadAction` sans effacer la saisie non enregistrée de l'autre. Un seul
	 * ferme la question : les trois règles de retrait sont parties au rattachement, et ce qui reste se
	 * relit d'un coup.
	 *
	 * `$absenceLocked` fige le régime d'absence (`getAbsenceLocked()`), `$closesOrderLocked` la commande
	 * figée à la clôture (`getClosesOrderLocked()`).
	 */
	public function getSettings(Contract $eContract, array $propertiesPayment, bool $absenceLocked, bool $closesOrderLocked, string $side = Contract::PRODUCER): string {

		$eProducer = $eContract['producer'];

		$absences = ($eContract['profile'] === Contract::SEASON_BASKET);

		$h = match($side) {
			Contract::PRODUCER => ProducerUi::getDeliveryInherited($eProducer, $absences),
			Contract::AMAP => ProducerUi::getDeliveryInheritedByAmap($eProducer, $absences)
		};

		$form = new \util\FormUi();

		$h .= $form->openAjax('/amap/contract:doUpdateSettings', self::getPaymentFormAttributes($eContract));

			$h .= $form->hidden('id', $eContract);

			$h .= $form->cards([
				['title' => s("La présentation"), 'content' => $form->dynamicGroups($eContract, ['description'])],
				['title' => s("Les souscriptions"), 'content' => $form->dynamicGroups($eContract, [
					'places', 'subscriptionEndAt',
					...match($eContract['profile']) {
						Contract::SEASON_BASKET => [],
						Contract::ORDER_BY_DATE => ['subscriptionEndClosesOrder']
					},
					'subscriptionDelay', 'subscriptionLate'
				], [
					...($closesOrderLocked ? ['subscriptionEndClosesOrder' => self::getClosesOrderLocked()] : []),
					...match($side) {
						Contract::PRODUCER => [],
						Contract::AMAP => ['subscriptionDelay' => self::getSubscriptionDelayByAmap()]
					}
				])],
				...match($eContract['profile']) {
					Contract::SEASON_BASKET => [
						// Le régime ouvre la carte : il dit si le minimum d'absences existe (`absencesMin`).
						['title' => s("L'engagement et les absences"), 'content' => $form->dynamicGroups($eContract, ['absence', 'absencesMin', 'absencesMax', 'absenceDelay', 'changeDelay', 'saleDelay'], $absenceLocked ? ['absence' => self::getAbsenceLocked()] : [])]
					],
					Contract::ORDER_BY_DATE => [
						['title' => s("L'engagement"), 'content' => $form->dynamicGroups($eContract, ['distributionsMin'])],
						['title' => s("Les commandes"), 'content' => $form->dynamicGroups($eContract, ['orderDelay'])]
					]
				},
				['title' => s("Le règlement"), 'content' => $eContract->assertUpdatePayment()
					? self::getPaymentModes($form, $eContract, $propertiesPayment, ($eContract['status'] === Contract::DRAFT) ? [] : self::getPaymentSigned())
					: $this->getPaymentLocked($eContract)
				],
				['title' => s("Le document d'engagement"), 'content' => $form->dynamicGroups($eContract, ['conditions'])],
			]);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * La fermeture des commandes d'une commande par date, en une ligne : « [4] jours avant, le mardi à
	 * 12:00 ». L'heure est celle que les dates portent (`orderTime`), la même quel que soit le délai
	 * d'un jour ou plus, et un champ vide prend le délai de l'AMAP, que le champ montre en
	 * filigrane. Le script recalcule le jour pendant la saisie (`AmapContract.refreshOrderDelay()`).
	 * À 0 jour, la ligne dit « le jour même » sans heure : la fermeture tombe au plus tôt de l'heure de
	 * l'AMAP et du début du créneau (`Contract::getOrderDeadline()`), que le champ ne connait pas.
	 */
	public static function getOrderDelayField(\util\FormUi $form, Contract $eContract): string {

		$eConfiguration = $eContract['eConfiguration'];
		$weekday = $eContract['orderWeekday'];

		if($eContract['orderDaysBefore'] === 0) {
			$label = s("le jour même");
		} else {
			$label = self::getOrderDelayLabel($eContract, ($weekday === NULL) ? NULL : lcfirst(\util\DateUi::getDayName($weekday)));
		}

		return $form->inputGroup(
			$form->number('orderDelay', $eContract['orderDelay'], [
				'min' => 0,
				'max' => self::getOrderDelayMax($eConfiguration),
				'placeholder' => $eConfiguration['orderEndDays'],
				'data-label-weekday' => self::getOrderDelayLabel($eContract, '{day}'),
				'data-label-empty' => self::getOrderDelayLabel($eContract, NULL),
				'data-label-same-day' => s("le jour même")
			] + self::getWeekdayAttributes($eConfiguration)).
			$form->addon($label)
		);

	}

	/** L'addon de la fermeture, sur celui de l'AMAP (`ConfigurationUi::getWindowLabel()`), à l'heure que les dates portent. */
	protected static function getOrderDelayLabel(Contract $eContract, ?string $day): string {

		return ConfigurationUi::getWindowLabel($day).' '.$eContract['orderTime'];

	}

	public static function getOrderDelayInfo(Contract $eContract): string {

		$eConfiguration = $eContract['eConfiguration'];

		if($eConfiguration['orderEndDays'] === NULL) {
			return \util\FormUi::info(s("Laissé vide, les commandes restent ouvertes jusqu'à la distribution."));
		}

		$empty = p(
			"Laissé vide, les commandes ferment avec celles de l'AMAP, {value} jour avant la distribution.",
			"Laissé vide, les commandes ferment avec celles de l'AMAP, {value} jours avant la distribution.",
			$eConfiguration['orderEndDays']
		);

		// Une AMAP qui ouvre le jour même ne laisse au contrat que le champ vide, une AMAP qui ouvre la
		// veille ne lui laisse que 0 (`Contract::orderDelay.beforeStart`).
		$bounds = match($eConfiguration->getOrderStartDaysBound()) {
			NULL => s("Le contrat peut fermer plus tôt ou plus tard que l'AMAP, au plus tard au début de la distribution."),
			0 => s("Les commandes de l'AMAP n'ouvrent que le jour de la distribution, et ce contrat ne peut pas les fermer plus tôt. Laissez le champ vide."),
			1 => s("Vous pouvez aussi saisir 0, les commandes du contrat ferment alors au début de la distribution."),
			default => s("Le contrat peut fermer plus tôt ou plus tard que l'AMAP, de {value} à 0 jour avant la distribution. À 0, ses commandes ferment au début de la distribution.", ['value' => self::getOrderDelayMax($eConfiguration)])
		};

		return \util\FormUi::info($empty.' '.$bounds);

	}

	/**
	 * Le plus long délai que l'ouverture de l'AMAP laisse au contrat (`Contract::orderDelay.beforeStart`).
	 * Une AMAP qui ouvre le jour même n'en laisse aucun et une AMAP sans ouverture fixe n'en borne aucun :
	 * le champ ne porte alors pas de borne, le refus du serveur dit le premier cas.
	 */
	protected static function getOrderDelayMax(Configuration $eConfiguration): ?int {

		$orderStartDays = $eConfiguration->getOrderStartDaysBound();

		if($orderStartDays === NULL or $orderStartDays === 0) {
			return NULL;
		}

		return $orderStartDays - 1;

	}

	/** Ce qu'il faut saisir quand le délai dépasse l'ouverture de l'AMAP, `$max` jours au plus. */
	public static function getOrderDelayMaxChoice(int $max): string {

		if($max < 0) {
			$choice = s("Laissez le champ vide.");
		} else if($max === 0) {
			$choice = s("Choisissez 0 pour fermer le jour de la distribution, ou laissez le champ vide.");
		} else {
			$choice = p(
				"Choisissez {value} jour ou moins, ou laissez le champ vide.",
				"Choisissez {value} jours ou moins, ou laissez le champ vide.",
				$max
			);
		}

		return $choice.' '.s("Pour un délai plus long, le bureau de l'AMAP doit d'abord ouvrir les commandes plus tôt.");

	}

	/**
	 * Le délai de R8, compté depuis la distribution. Le jour où les paniers sont connus se dit dessous
	 * (`getSaleDaysInfo()`), et le script le recalcule pendant la saisie du délai comme des absences
	 * (`AmapContract.refreshSaleDays()`).
	 */
	public static function getSaleDaysField(\util\FormUi $form, Contract $eContract): string {

		$eConfiguration = $eContract['eConfiguration'];

		$attributes = ['min' => 0];

		if($eConfiguration['day'] !== NULL) {
			$attributes += [
				'data-label-delay' => self::getSaleDaysText($eConfiguration, '{day}', FALSE),
				'data-label-absences' => self::getSaleDaysText($eConfiguration, '{day}', TRUE)
			] + self::getWeekdayAttributes($eConfiguration);
		}

		return $form->inputGroup(
			$form->number('saleDelay', $eContract['saleDelay'], $attributes).
			$form->addon(s("jours avant la distribution"))
		);

	}

	/**
	 * Le jour où les paniers sont connus (`ContractLib::prepareSettings()`). Rien quand l'AMAP n'a pas
	 * choisi son jour de distribution, faute de jour à nommer.
	 */
	public static function getSaleDaysInfo(Contract $eContract): string {

		$eConfiguration = $eContract['eConfiguration'];

		if($eConfiguration['day'] === NULL) {
			return '';
		}

		$text = self::getSaleDaysText($eConfiguration, lcfirst(\util\DateUi::getDayName($eContract['saleWeekday'])), $eContract['saleAfterAbsences']);

		return \util\FormUi::info($text, id: 'amap-contract-sale-days');

	}

	protected static function getSaleDaysText(Configuration $eConfiguration, string $day, bool $absences): string {

		$values = [
			'day' => '<b>'.$day.'</b>',
			'delivery' => lcfirst(\util\DateUi::getDayName(Configuration::WEEKDAYS[$eConfiguration['day']]))
		];

		return $absences
			? s("Soit le {day}, au lendemain du dernier jour d'absence, pour une distribution le {delivery}.", $values)
			: s("Soit le {day}, pour une distribution le {delivery}.", $values);

	}

	/** Ce que le script lit pour nommer un jour pendant la saisie d'un délai, comme `configuration.js`. */
	protected static function getWeekdayAttributes(Configuration $eConfiguration): array {

		$weekdays = [];

		foreach(Configuration::WEEKDAYS as $weekday) {
			$weekdays[$weekday] = lcfirst(\util\DateUi::getDayName($weekday));
		}

		return [
			'data-weekday' => ($eConfiguration['day'] === NULL) ? '' : Configuration::WEEKDAYS[$eConfiguration['day']],
			'data-weekdays' => json_encode($weekdays)
		];

	}

	/**
	 * Le règlement que l'onglet Paramètres ne propose plus : la phrase de la relecture et ses échéances,
	 * sans champ, `doUpdateSettings` ne l'écrivant pas. Seul un producteur retiré en dit la raison, qui
	 * est une règle de l'AMAP ; un compte qui ne prépare pas le contrat le lit sans plus.
	 */
	protected function getPaymentLocked(Contract $eContract): string {

		$rule = fn(string $label, string $value) => '<div class="util-presentation-row"><dt>'.$label.'</dt><dd>'.$value.'</dd></div>';

		$h = '<dl class="util-presentation util-presentation-1 util-presentation-max-content">';

			$h .= $rule(s("Règlement"), self::getRulePayment($eContract));

			if($eContract->asksPaymentDates() and $eContract['paymentDates'] !== NULL) {
				$h .= $rule(self::getPaymentDatesLabel($eContract), self::getRulePaymentDates($eContract));
			}

		$h .= '</dl>';

		if($eContract->acceptUpdatePayment() === FALSE) {
			$h .= \util\FormUi::info(s("Ce producteur ne fait plus partie de l'AMAP, son règlement ne change plus jusqu'à la fin du contrat."));
		}

		return $h;

	}

	/**
	 * Le régime d'absence quand une souscription signée ou résiliée du contrat porte déjà une absence :
	 * il se lit et ne se propose plus, puisque `Contract::absence.locked` refuserait tout autre régime
	 * à l'envoi. Il part tout de même en champ caché, `doUpdateSettings` construisant `absence` avec le
	 * reste du formulaire, et une propriété absente du POST y valant `NULL`.
	 */
	protected static function getAbsenceLocked(): \Closure {

		return function(\PropertyDescriber $d) {
			$d->field = fn(\util\FormUi $form, Contract $e) => $form->hidden('absence', $e['absence']).
				$form->fake($d->values[$e['absence']], \Asset::icon('lock-fill')).
				\util\FormUi::info(s("Une absence est déjà posée sur ce contrat, ce choix ne peut plus changer."));
		};

	}

	/**
	 * Ce que les dates et les nombres de règlements changent aux souscriptions déjà signées, sous leurs
	 * libellés sur l'onglet Paramètres d'un contrat publié (planche 3, Q9). Une date changée repose les
	 * échéances à venir (`SubscriptionPaymentLib::synchronizeByContract()`), un nombre décoché ne
	 * touche aucune souscription (`SubscriptionPaymentLib::getDueDatesCounted()`), un minimum changé
	 * repartage les échéances à venir (`ContractLib::update()`, planche amap-b25-minimum, Q1).
	 */
	protected static function getPaymentSigned(): array {

		return [
			'paymentDates' => function(\PropertyDescriber $d) {
				$d->labelAfter = \util\FormUi::info(s("Changer ou retirer une date recalcule les échéances à venir des souscriptions signées. Une souscription en 3 fois passe en 2 fois si le contrat n'a plus que 2 dates. Une échéance réglée ou passée garde sa date."));
			},
			'paymentCounts' => function(\PropertyDescriber $d) {
				$d->labelAfter = \util\FormUi::info(s("L'adhérent choisit en souscrivant. Décocher un nombre ne change aucune souscription signée."));
			},
			'paymentMin' => function(\PropertyDescriber $d) {
				$d->labelAfter = \util\FormUi::info(s("Changer le minimum recalcule les échéances à venir des souscriptions signées."));
			}
		];

	}

	/**
	 * Le délai d'inscription lu par le bureau, qui le règle aussi : le libellé du describer parle au
	 * producteur, et seul le sujet change (décidé le 2026-11-23).
	 */
	protected static function getSubscriptionDelayByAmap(): \Closure {

		return function(\PropertyDescriber $d) {
			$d->label = s("Inscriptions par le producteur, le bureau ou le référent");
		};

	}

	/**
	 * La commande figée à la clôture quand une souscription du contrat est signée ou résiliée : un
	 * interrupteur verrouillé, puisque `Contract::subscriptionEndClosesOrder.signed` refuserait tout
	 * autre choix à l'envoi. Il part en champ caché pour la même raison que le régime d'absence
	 * (`getAbsenceLocked()`), et la raison remplace l'aide de l'interrupteur.
	 */
	protected static function getClosesOrderLocked(): \Closure {

		return function(\PropertyDescriber $d) {
			$d->after = NULL;
			$d->field = fn(\util\FormUi $form, Contract $e) => $form->hidden('subscriptionEndClosesOrder', $e['subscriptionEndClosesOrder'] ? '1' : '').
				\util\TextUi::switch(['disabled' => TRUE], $e['subscriptionEndClosesOrder']).
				\util\FormUi::info(s("Une souscription est déjà signée sur ce contrat, ce choix ne peut plus changer et la clôture ne peut plus avancer."));
		};

	}

	/**
	 * Le refus de la clôture sur une commande figée (`Contract::subscriptionEndAt.closesOrder`), sur la
	 * clôture postée et celle que le contrat porte encore : une clôture avancée après une signature
	 * nomme la plus proche qu'il accepte, une clôture absente dit si elle manque ou si elle est vidée.
	 */
	public static function getClosesOrderRefusal(Contract $eContract, ?string $subscriptionEndAt): string {

		if($subscriptionEndAt !== NULL) {
			return s("Choisissez le {value} ou une date plus tardive.", \util\DateUi::numeric($eContract['subscriptionEndAt'], \util\DateUi::DAY_MONTH));
		} else if($eContract['subscriptionEndAt'] === NULL) {
			return s("Choisissez une clôture des souscriptions pour figer les commandes.");
		} else {
			return s("La clôture des souscriptions fige les commandes, choisissez-en une.");
		}

	}

	/* ------------------------------------------------------------------ les états */

	public static function getStageBadge(Contract $eContract): string {
		return self::getBadge($eContract->getStageShown());
	}

	protected static function getBadge(string $stage): string {

		[$label, $color] = self::getStageTone($stage);

		return '<span class="badge badge-'.$color.'">'.$label.'</span>';

	}

	protected static function getStageTone(string $stage): array {

		return match($stage) {
			Contract::DRAFT => [s("Brouillon"), 'draft'],
			Contract::STAGE_OPEN => [s("Souscriptions ouvertes"), 'confirmed'],
			Contract::STAGE_RUNNING => [s("En cours"), 'delivered'],
			Contract::STAGE_FINISHED => [s("Terminé"), 'expired'],
			Contract::STAGE_CLOSED => [s("Souscriptions closes"), 'expired'],
			Contract::ARCHIVED => [s("Archivé"), 'canceled']
		};

	}

	public static function getPeriod(Contract $eContract): string {

		if($eContract->hasPeriod() === FALSE) {
			return s("période à choisir");
		}

		return s("du {start} au {end}", [
			'start' => \util\DateUi::numeric($eContract['startAt'], \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($eContract['endAt'], \util\DateUi::DATE)
		]);

	}

	/**
	 * La période telle que l'adhérent la vivra, de la première à la dernière distribution qu'elle
	 * couvre, pour les écrans qui ont posé `cDistribution`. Seul l'affichage part des distributions :
	 * les bornes enregistrées restent celles qu'on a saisies, et un début posé un mardi pour une
	 * distribution le samedi se lit au samedi sans que `startAt` change.
	 */
	public static function getPeriodDistributed(Contract $eContract): string {

		if($eContract['cDistribution']->empty()) {
			return self::getPeriod($eContract);
		}

		return s("du {start} au {end}", [
			'start' => \util\DateUi::numeric($eContract['cDistribution']->first()['shopDate']['deliveryDate'], \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($eContract['cDistribution']->last()['shopDate']['deliveryDate'], \util\DateUi::DATE)
		]);

	}

	/**
	 * Au producteur dont le collectif a publié le contrat : l'adresse mène à sa fiche côté
	 * producteur, là où il suit les souscriptions.
	 */
	public static function getPublishedMail(Contract $eContract, \user\User $eUser): array {

		$eStructureAmap = $eContract['producer']['amap'];
		$eStructureProducer = $eContract['producer']['producer'];

		$items = [
			[s("Contrat"), encode($eContract['name'])],
			[s("Période"), self::getPeriod($eContract)]
		];

		if($eUser->notEmpty()) {
			$items[] = [s("Publié par"), \user\UserUi::name($eUser)];
		}

		$intro = s("Bonjour,")."\n\n".s("{amap} a publié le contrat « {name} » préparé pour votre structure. Les adhérents peuvent y souscrire dès maintenant.", [
			'amap' => encode($eStructureAmap['name']),
			'name' => encode($eContract['name'])
		]);

		$url = \Lime::getUrl().self::urlContract($eStructureProducer, $eContract);

		$rows = \main\MailStructureUi::getText(nl2br($intro));
		$rows .= \main\MailStructureUi::getItems($items);
		$rows .= \main\MailStructureUi::getAction(s("Voir le contrat"), $url);

		$text = \main\MailStructureUi::toText($intro)."\n\n".\main\MailStructureUi::getItemsText($items)."\n".$url;

		$subject = s("{amap} a publié votre contrat « {name} »", [
			'amap' => $eStructureAmap['name'],
			'name' => $eContract['name']
		]);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows);

	}

	public static function getProfiles(): array {

		return [
			Contract::SEASON_BASKET => s("Livraisons régulières"),
			Contract::ORDER_BY_DATE => s("Commande par date")
		];

	}

	/**
	 * Le choix d'un profil à l'ouverture d'un contrat, dit par sa finalité : qui choisit ce que reçoit
	 * l'adhérent. La fiche du contrat le rappelle sous ce même intitulé, des deux côtés (`getTerms()`).
	 * Le nom du profil (`getProfiles()`) reste celui des autres écrans qui le rappellent.
	 */
	protected static function getProfileTitle(string $profile, string $side): string {

		return match($profile) {
			Contract::SEASON_BASKET => match($side) {
				Contract::PRODUCER => s("Vous choisissez ce que reçoit l'adhérent"),
				Contract::AMAP => s("Le producteur choisit ce que reçoit l'adhérent")
			},
			Contract::ORDER_BY_DATE => s("L'adhérent compose sa commande")
		};

	}

	/**
	 * La ligne qui suit le choix d'un profil. Au producteur, ce que le type lui fera fixer à la marche
	 * des produits : la quantité d'une distribution, ou les deux bornes d'une commande. Au collectif,
	 * qui ne compose pas les produits, ce que fait l'adhérent : une souscription porte un seul produit
	 * du contrat (`Subscription.product`).
	 */
	protected static function getProfileLead(string $profile, string $side): string {

		return match($profile) {
			Contract::SEASON_BASKET => match($side) {
				Contract::PRODUCER => s("Vous fixez la quantité qu'il reçoit à chaque distribution."),
				Contract::AMAP => s("Il souscrit pour la durée du contrat à l'un des produits du producteur et le reçoit à chaque distribution.")
			},
			Contract::ORDER_BY_DATE => match($side) {
				Contract::PRODUCER => s("Il commande à chaque date, entre le minimum et le maximum que vous fixez."),
				Contract::AMAP => s("Il choisit ses produits et ses quantités, date par date.")
			}
		};

	}

	/**
	 * Ce que porte un formulaire qui règle le règlement, sur l'onglet Paramètres, dans le panneau de la
	 * dernière marche et sur la marche « Le règlement » : le virement et le chèque y sont désignés par
	 * leur identifiant, que `contractPayment.js` lit pour ouvrir l'IBAN et l'ordre quand on les coche,
	 * comme le formulaire de la cotisation (`ConfigurationUi::getMembershipForm()`).
	 */
	public static function getPaymentFormAttributes(Contract $eContract, string $class = ''): array {

		$eContract->expects(['eMethodTransfer', 'eMethodCheck', 'eMethodCard', 'walletOnline']);

		return [
			'class' => trim('amap-contract-payment '.$class),
			'data-transfer' => $eContract['eMethodTransfer']->empty() ? '' : $eContract['eMethodTransfer']['id'],
			'data-check' => $eContract['eMethodCheck']->empty() ? '' : $eContract['eMethodCheck']['id'],
			'data-card' => $eContract['eMethodCard']->empty() ? '' : $eContract['eMethodCard']['id'],
			'data-wallet-online' => $eContract['walletOnline'] ? '1' : ''
		];

	}

	/**
	 * Le règlement sur la marche « Le règlement », l'onglet Paramètres et le panneau de la dernière
	 * marche : le mode en quatre cartes, puis ce qu'il demande. `$properties` est la liste que l'écran
	 * appelant rend (`ContractLib::getPropertiesPayment()`), bornée par lui à ce qu'il montre.
	 *
	 * Les champs ne sont rendus qu'une fois, sous les cartes : trois modes partagent les moyens,
	 * l'ordre du chèque et les dates. `contractPayment.js` masque ceux que le mode coché ne demande pas.
	 *
	 * La cagnotte et l'échéancier disent en plus si leurs adhérents peuvent payer par carte, un réglage
	 * du producteur et non du contrat (décision du 12/10) : une ligne sans champ, avec le chemin vers ce
	 * réglage pour qui gère la structure productrice (`getPaymentWalletOnline()`).
	 *
	 * `$dsCallback` retouche le describer d'une propriété pour l'écran qui appelle, comme
	 * `FormUi::dynamicGroups()` le reçoit.
	 */
	public static function getPaymentModes(\util\FormUi $form, Contract $eContract, array $properties, array $dsCallback = []): string {

		\Asset::js('amap', 'contractPayment.js');
		\Asset::css('amap', 'contract.css');

		$eContract->expects(['paymentMode']);

		// Les cartes s'écrivent à la main, comme `util-choices-cards` le demande (`/design`, fiche
		// choices) : la case par `inputRadio()`, le titre en gras, ce qu'entraine le mode dessous.
		$cards = '<div class="util-choices util-choices-cards">';
			foreach([Contract::WALLET, Contract::SCHEDULE, Contract::SALE, Contract::INVOICE] as $mode) {
				$cards .= '<label class="util-choice">';
					$cards .= $form->inputRadio('paymentMode', $mode, NULL, $eContract['paymentMode']);
					$cards .= '<b>'.self::getPaymentModeTitle($mode).'</b>';
					$cards .= '<span>'.self::getPaymentModeLead($mode).'</span>';
				$cards .= '</label>';
			}
		$cards .= '</div>';

		// `nested: TRUE` pose `form-group-nested`, qui soustrait chaque groupe à la grille de
		// `.form-columns div.form-group` (`form.css`) : les cartes et ce que le mode demande tiennent
		// toute la largeur, sans colonne de libellé vide, et chaque libellé passe au-dessus de son champ.
		// Le refus du mode s'écrit dans le libellé vide du groupe des cartes (`lime.js`), au-dessus d'elles,
		// tant que le `FormUi` appelant est à deux colonnes : à une colonne, ce libellé n'existe pas et le
		// refus passerait sous les cartes.
		$h = $form->group(content: $cards, attributes: ['data-wrapper' => 'paymentMode'], nested: TRUE);

		foreach(array_diff($properties, ['paymentMode']) as $property) {
			$h .= $form->dynamicGroup($eContract, $property, $dsCallback[$property] ?? NULL, nested: TRUE);
		}

		$h .= self::getPaymentWalletOnline($form, $eContract);

		return $h;

	}

	/** Le titre de la carte d'un mode de règlement (`getPaymentModes()`). */
	protected static function getPaymentModeTitle(string $mode): string {

		return match($mode) {
			Contract::WALLET => s("Par une cagnotte"),
			Contract::SCHEDULE => s("Avec un échéancier"),
			Contract::SALE => s("À chaque distribution"),
			Contract::INVOICE => s("Sur facture")
		};

	}

	/** Ce qu'entraine un mode de règlement, sous le titre de sa carte (`getPaymentModes()`). */
	protected static function getPaymentModeLead(string $mode): string {

		return match($mode) {
			Contract::WALLET => s("L'adhérent la recharge quand il veut, et chaque distribution livrée en retire son montant."),
			Contract::SCHEDULE => s("L'adhérent règle le contrat en échéances, aux dates que vous fixez."),
			Contract::SALE => s("L'adhérent vous règle chaque distribution, le jour même."),
			Contract::INVOICE => s("Vous facturez les distributions livrées, chaque mois ou à chaque distribution.")
		};

	}

	/**
	 * La carte, sous la cagnotte comme sous l'échéancier : les deux passent par la recharge en ligne
	 * de la cagnotte, qui règle une échéance sous l'échéancier (`SubscriptionPaymentLib::payByRefill()`).
	 * Les mots des deux modes sont rendus (`getPaymentWords()`), le groupe n'étant visible que sous
	 * l'un d'eux.
	 *
	 * Le lien n'est montré qu'à qui gère la structure productrice : le réglage des cagnottes est le
	 * sien. Les autres membres ouvrent la page, mais son enregistrement le leur refuse.
	 */
	protected static function getPaymentWalletOnline(\util\FormUi $form, Contract $eContract): string {

		$eContract->expects(['paymentMode', 'walletOnline', 'producer' => ['producer']]);

		$eStructureProducer = $eContract['producer']['producer'];

		$h = '<p class="mb-0">';

			$h .= $eContract['walletOnline']
				? self::getPaymentWords($eContract, s("Les adhérents règlent leurs échéances par carte ou par chèque."), s("Les adhérents rechargent leur cagnotte par carte ou par chèque."))
				: self::getPaymentWords($eContract, s("Les adhérents règlent leurs échéances par chèque, le paiement par carte n'est pas ouvert."), s("Les adhérents rechargent leur cagnotte par chèque, la recharge par carte n'est pas ouverte."));

			if($eStructureProducer->canManage()) {
				$h .= ' '.self::getPaymentWords($eContract, self::getPaymentScheduleCardLink($eContract), '<a href="/selling/configuration:updateWallet?id='.$eStructureProducer['id'].'">'.($eContract['walletOnline']
					? s("Paramétrer la recharge par carte")
					: s("Ouvrir la recharge par carte")).'</a>');
			}

		$h .= '</p>';

		return $form->group(self::getPaymentWords($eContract, s("Paiement par carte"), s("Recharge de la cagnotte")), $h, [
			'data-wrapper' => 'walletOnline',
			'for' => FALSE,
			'class' => Contract::settlesByWallet($eContract['paymentMode']) ? '' : 'hide'
		], nested: TRUE);

	}

	/**
	 * Sous l'échéancier, le lien mène à la section de la recharge des cagnottes, où le paiement par
	 * carte d'une échéance se règle (`SubscriptionPaymentLib::payByRefill()`). La recharge ouverte
	 * sans Stripe ni SumUp pour l'encaisser, le geste qui reste est de les relier.
	 */
	protected static function getPaymentScheduleCardLink(Contract $eContract): string {

		$eContract->expects(['walletOnline', 'walletPartnerMissing', 'producer' => ['producer']]);

		$eStructureProducer = $eContract['producer']['producer'];

		if($eContract['walletPartnerMissing']) {
			return '<a href="'.\structure\StructureUi::urlPaymentStripe($eStructureProducer).'">'.s("Relier Stripe ou SumUp").'</a>';
		}

		return '<a href="/selling/configuration:updateWallet?id='.$eStructureProducer['id'].'#wallet-online">'.($eContract['walletOnline']
			? s("Paramétrer le paiement par carte")
			: s("Ouvrir le paiement par carte")).'</a>';

	}

	/**
	 * Les dates d'échéance, une par ligne, sur le geste des postes de permanence
	 * (`ConfigurationUi::getDutyListForm()`), arbitré le 03/10 sur la planche
	 * `amap-b1-echeances` (piste A).
	 *
	 * Le `hidden` vide part en tête, comme dans `FormUi::checkboxes()` : une liste vidée arrive ainsi
	 * à `build()`, où l'étape `sort` retire la chaîne vide et rend `NULL`. Sans lui, retirer la
	 * dernière ligne ne posterait rien, et `NULL` voudrait dire « non posté ».
	 *
	 * Une liste vide s'ouvre sans ligne, à la différence des postes : le vide est une réponse
	 * (une seule échéance). Le gabarit vit dans le formulaire, son contenu n'étant pas posté.
	 *
	 * Le plafond est celui de l'étape `tooMany`, le nombre de distributions du contrat, que
	 * `ContractLib::prepareSettings()` pose.
	 *
	 * « Une échéance par mois » remplace les lignes par la première distribution de chaque mois
	 * (`ContractLib::getPaymentDatesMonthly()`, posées avec les réglages), que le producteur change
	 * ensuite à la main (planche 3, Q2). Les dates partent dans `data-dates`, `contractPayment.js` en fait des lignes.
	 */
	public static function getPaymentDatesField(\util\FormUi $form, Contract $eContract): string {

		$eContract->expects(['paymentDates', 'cDistribution', 'paymentDatesMonthly']);

		$h = $form->hidden('paymentDates[]', '');

		$h .= '<div id="amap-contract-payment-lines">';

			if($eContract['paymentDates'] !== NULL) {
				foreach($eContract['paymentDates'] as $paymentDate) {
					$h .= self::getPaymentDateLine($form, $paymentDate);
				}
			}

		$h .= '</div>';

		$h .= '<template id="amap-contract-payment-template">'.self::getPaymentDateLine($form, NULL).'</template>';

		// `onrender` et non un appel en fin de fichier : l'onglet arrive par ajax, comme la liste des
		// postes, et une liste déjà au plafond montrerait sinon un bouton que le serveur refusera.
		if($eContract['paymentDatesMonthly'] !== []) {
			$h .= '<a id="amap-contract-payment-monthly" class="btn btn-outline-primary" data-dates="'.encode(implode(',', $eContract['paymentDatesMonthly'])).'">'.\Asset::icon('calendar3').' '.s("Une échéance par mois").'</a> ';
		}

		$h .= '<a id="amap-contract-payment-add" onrender="AmapContractPayment.refresh()" class="btn btn-outline-primary" data-limit="'.$eContract['cDistribution']->count().'">'.\Asset::icon('plus-circle').' '.s("Ajouter une échéance").'</a>';

		return $h;

	}

	/**
	 * Les nombres de règlements proposés, en pastilles, de 1 au nombre de distributions du contrat,
	 * plafond des dates. `contractPayment.js` cache ceux qui dépassent les dates posées et ne sont pas
	 * cochés, que l'étape `range` refuse.
	 */
	public static function getPaymentCountsField(\util\FormUi $form, Contract $eContract): string {

		$eContract->expects(['paymentCounts', 'cDistribution']);

		$values = [];

		for($paymentCount = 1; $paymentCount <= max(1, $eContract['cDistribution']->count()); $paymentCount++) {
			$values[$paymentCount] = p("{value} fois", "{value} fois", $paymentCount);
		}

		$h = '<div class="util-filter-options-field" id="amap-contract-payment-counts">';
			$h .= $form->checkboxes('paymentCounts[]', $values, $eContract['paymentCounts'] ?? [], ['all' => FALSE]);
		$h .= '</div>';

		// Les dates de chaque nombre coché, que `contractPayment.js` remplit d'après les lignes posées.
		$h .= '<div class="form-info mt-1" id="amap-contract-payment-by-count" data-and="'.encode(s("{list} et {last}", ['list' => '{list}', 'last' => '{last}'])).'">';
			foreach(array_keys($values) as $paymentCount) {
				$h .= '<span class="hide" data-count="'.$paymentCount.'">'.p("En {value} fois, le {dates}.", "En {value} fois, les {dates}.", $paymentCount, ['dates' => '<span class="amap-contract-payment-count-dates"></span>']).' </span>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'aide du minimum par échéance, qui suit la saisie : vide, il n'y a pas de minimum ; rempli, ce
	 * qu'il change pour l'adhérent. `contractPayment.js` passe d'une phrase à l'autre, lues sur le nœud
	 * et écrites en texte.
	 */
	public static function getPaymentMinInfo(Contract $eContract): string {

		$eContract->expects(['paymentMin']);

		$empty = s("Laissé vide, les échéances n'ont pas de minimum.");
		$filled = s("Quand le montant de son contrat ne le permet pas, l'adhérent règle en moins de fois.");

		return '<div class="form-info" id="amap-contract-payment-min-info" data-label-empty="'.encode($empty).'" data-label-filled="'.encode($filled).'">'.(($eContract['paymentMin'] === NULL) ? $empty : $filled).'</div>';

	}

	/**
	 * Un mot du règlement qui change sous la cagnotte, où les moyens sont ceux de la recharge : les
	 * deux sont rendus, et `contractPayment.js` montre celui du mode coché.
	 */
	public static function getPaymentWords(Contract $eContract, string $other, string $wallet): string {
		return '<span class="'.self::getPaymentWordClass($eContract, FALSE).'">'.$other.'</span><span class="'.self::getPaymentWordClass($eContract, TRUE).'">'.$wallet.'</span>';
	}

	protected static function getPaymentWordClass(Contract $eContract, bool $forWallet): string {

		$eContract->expects(['paymentMode']);

		$visible = (($eContract['paymentMode'] === Contract::WALLET) === $forWallet);

		return ($forWallet ? 'amap-contract-payment-wallet' : 'amap-contract-payment-other').($visible ? '' : ' hide');

	}

	protected static function getPaymentDateLine(\util\FormUi $form, ?string $paymentDate): string {

		return $form->inputGroup(
			$form->date('paymentDates[]', $paymentDate).
			'<a class="btn btn-outline-primary amap-contract-payment-remove">'.\Asset::icon('x-lg').' '.s("Retirer").'</a>',
			['class' => 'amap-contract-payment-line mb-1']
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Contract::model()->describer($property, [
			'name' => s("Nom du contrat"),
			'description' => s("Description du contrat"),
			// ⚠️ **Libellé d'hypothèse, jusqu'à la recette.** Il suit le nom de la première
			// marche : le même choix ne peut pas s'appeler « départ » sur l'onglet Paramètres et « type de
			// contrat » dans le tunnel.
			'profile' => s("Type de contrat"),
			'startAt' => s("Première distribution"),
			'endAt' => s("Dernière distribution"),
			'places' => s("Nombre de places"),
			'subscriptionEndAt' => s("Clôture des souscriptions"),
			'subscriptionEndClosesOrder' => s("Figer la commande de l'adhérent à la clôture des souscriptions"),
			'subscriptionDelay' => s("Inscriptions par vous, le bureau ou le référent"),
			'subscriptionLate' => s("Entrée en cours de contrat"),
			'distributionsMin' => s("Minimum de distributions"),
			'absencesMin' => s("Minimum d'absences"),
			'absencesMax' => s("Maximum d'absences"),
			'absence' => s("La livraison d'une absence est"),
			'absenceDelay' => s("Délai de prévenance"),
			'changeDelay' => s("Changement de produit sur demande"),
			'saleDelay' => s("Livraisons à préparer connues"),
			'orderDelay' => s("Fermeture des commandes"),
			'paymentDates' => s("Échéances"),
			'paymentCounts' => s("Nombres de règlements proposés"),
			'paymentMin' => s("Minimum par échéance"),
			'paymentOnline' => s("Paiement en ligne"),
			'paymentMode' => s("Mode de règlement"),
			'invoicing' => s("Rythme de facturation"),
			'paymentMethods' => s("Moyens acceptés"),
			'paymentMethodDefault' => s("Moyen par défaut"),
			'paymentCheckOrder' => s("Chèque à l'ordre de"),
			'paymentIban' => s("IBAN"),
			'paymentTransferLabel' => s("Libellé du virement"),
			'conditions' => s("Conditions particulières")
		]);

		switch($property) {

			case 'description' :
				$d->attributes = ['data-limit' => Contract::model()->getPropertyRange('description')[1]];
				break;

			case 'profile' :
				$d->values = self::getProfiles();
				break;

			case 'subscriptionEndClosesOrder' :
				$d->field = 'switch';
				$d->after = \util\FormUi::info(s("Après la clôture, l'adhérent qui a signé ne peut plus modifier sa commande, vous seul la modifiez."));
				break;

			case 'subscriptionDelay' :
				$d->append = s("jours après la clôture");
				break;

			case 'subscriptionLate' :
				$d->values = fn(Contract $e) => [
					Contract::DENIED => s("refusée"),
					Contract::PRORATA => match($e['profile']) {
						Contract::SEASON_BASKET => s("acceptée, montant au prorata des distributions restantes"),
						Contract::ORDER_BY_DATE => s("acceptée, minimum ramené aux distributions restantes")
					}
				];
				break;

			// Une commande par date n'a pas d'absence, et son aide ne compte rien.
			case 'distributionsMin' :
				$d->after = \util\FormUi::info(s("Laissé vide, une seule date suffit."));
				break;

			// Un contrat en report n'a pas de minimum (`Contract::absencesMin.postponed`) : le champ se cache,
			// et `AmapContract.refreshAbsences()` le montre de nouveau quand le régime passe en déduction.
			case 'absencesMin' :
				$d->group = fn(Contract $e): array => ($e['absence'] === Contract::POSTPONE) ? ['class' => 'hide'] : [];
				$d->after = \util\FormUi::info(s("Laissé vide, l'adhérent peut retenir toutes les distributions. Égal au maximum, le nombre d'absences est exact."));
				break;

			// ⚠️ Le nombre de distributions n'est pas dans l'intitulé : il se dérive de la période, il
			// change quand le collectif change sa saison, et un intitulé qui le porterait mentirait
			// entre deux affichages. L'aide le dit, recomptée à la saisie.
			case 'absencesMax' :
				$d->attributes = fn(\util\FormUi $form, Contract $e): array => self::getAbsencesAttributes($e);
				$d->after = fn(\util\FormUi $form, Contract $e) => self::getAbsencesInfo($e);
				break;

			case 'absence' :
				$d->values = [
					Contract::POSTPONE => s("reportée sur une autre distribution"),
					Contract::DEDUCT => s("déduite du montant du contrat")
				];
				break;

			case 'absenceDelay' :
				$d->append = s("jours avant la distribution");
				break;

			case 'changeDelay' :
				$d->append = s("premières distributions de la souscription");
				$d->after = \util\FormUi::info(s("Laissé vide, l'adhérent ne peut pas demander à changer de produit."));
				break;

			// La ligne de chacun des deux délais nomme le jour où il tombe, comme celle des réglages de
			// l'AMAP (`ConfigurationUi::getWindowField()`). `dynamicField()` appelle la fermeture par
			// `Closure::call()`, qui rebase la portée : la classe est nommée, jamais `self::`.
			case 'saleDelay' :
				$d->field = fn(\util\FormUi $form, Contract $e) => ContractUi::getSaleDaysField($form, $e);
				$d->after = fn(\util\FormUi $form, Contract $e) => ContractUi::getSaleDaysInfo($e);
				break;

			case 'orderDelay' :
				$d->field = fn(\util\FormUi $form, Contract $e) => ContractUi::getOrderDelayField($form, $e);
				$d->after = fn(\util\FormUi $form, Contract $e) => ContractUi::getOrderDelayInfo($e);
				// Un délai enregistré que l'ouverture de l'AMAP a dépassé depuis garde sa valeur et se montre
				// en erreur dès l'affichage, avec le refus que son envoi recevrait : le navigateur bloque
				// l'envoi sur la borne du champ sans rien en dire, et le serveur refuserait tout le formulaire.
				// Le message va dans le libellé, où `Lime.Alert.showErrors()` pose celui d'un groupe, et l'envoi
				// suivant le retire avec la classe, comme tout refus (`Lime.Alert.hideErrors()`).
				$d->group = fn(Contract $e) => $e->acceptOrderDelay($e['orderDelay']) ? [] : ['class' => 'form-error-wrapper'];
				$d->labelAfter = fn(Contract $e) => $e->acceptOrderDelay($e['orderDelay']) ? '' : '<p class="form-error-message">'.AlertUi::getError('Contract::orderDelay.beforeStart')($e).'</p>';
				break;

			case 'paymentDates' :
				// `ContractUi::` et non `self::` : `dynamicField()` appelle la fermeture par
				// `Closure::call()`, qui rebase la portée sur `PropertyDescriber`.
				$d->field = fn(\util\FormUi $form, Contract $e) => ContractUi::getPaymentDatesField($form, $e);
				$d->labelAfter = \util\FormUi::info(s("L'adhérent les voit. Une date passée ne bloque aucune distribution."));
				// Masquées et non retirées sous un mode sans échéance : le formulaire les reposte telles
				// quelles, et un retour à un autre mode les retrouve.
				$d->group = fn(Contract $e) => $e->asksPaymentDates() ? [] : ['class' => 'hide'];
				break;

			case 'paymentCounts' :
				$d->field = fn(\util\FormUi $form, Contract $e) => ContractUi::getPaymentCountsField($form, $e);
				$d->label = s("Vous proposez de régler en");
				$d->labelAfter = \util\FormUi::info(s("L'adhérent choisit en souscrivant."));
				$d->group = fn(Contract $e) => $e->asksPaymentCounts() ? [] : ['class' => 'hide'];
				break;

			case 'paymentMin' :
				$d->unit = s("€");
				$d->after = fn(\util\FormUi $form, Contract $e) => ContractUi::getPaymentMinInfo($e);
				$d->group = fn(Contract $e) => $e->asksPaymentCounts() ? [] : ['class' => 'hide'];
				break;

			case 'paymentOnline' :
				$d->field = 'switch';
				break;

			case 'paymentMode' :
				$d->required = TRUE;
				// Les libellés restent en minuscules : la fiche d'un adhérent les reprend en cours de
				// phrase (« comme le contrat, sur facture »). Les cartes du réglage ont les leurs
				// (`getPaymentModes()`). La cagnotte vient en tête : une AMAP se règle d'avance.
				$d->values = [
					Contract::WALLET => s("par une cagnotte que l'adhérent recharge, débitée à chaque distribution"),
					Contract::SCHEDULE => s("avec un échéancier"),
					Contract::SALE => s("à chaque distribution, le jour même"),
					Contract::INVOICE => s("sur facture")
				];
				break;

			case 'invoicing' :
				$d->field = 'radio';
				$d->required = TRUE;
				$d->values = [
					Contract::MONTHLY => s("chaque mois"),
					Contract::BY_DELIVERY => s("à chaque distribution")
				];
				$d->group = fn(Contract $e) => ($e['paymentMode'] === Contract::INVOICE) ? [] : ['class' => 'hide'];
				break;

			case 'paymentMethods' :
				// En pastilles, comme les jours d'une vente (planche 3, Q7). Sous la cagnotte, ce sont les
				// moyens de recharge, et la carte n'y est proposée qu'avec la recharge par carte ouverte
				// chez le producteur (`ContractLib::acceptWalletOnline()`) : `contractPayment.js` la cache
				// sinon. Seule la cagnotte change ses mots (`getPaymentWords()`).
				$d->field = function(\util\FormUi $form, Contract $e): string {

					$values = [];

					foreach($e['cPaymentMethodAvailable'] as $eMethod) {
						$values[$eMethod['id']] = \payment\MethodUi::getName($eMethod);
					}

					return '<div class="util-filter-options-field" onrender="AmapContractPayment.refreshMode(this.firstParent(\'form\'))">'.$form->checkboxes('paymentMethods[]', $values, $e['paymentMethods'], ['all' => FALSE]).'</div>';

				};
				$d->label = fn(Contract $e) => ContractUi::getPaymentWords($e, s("Moyens acceptés"), s("Moyens de recharge acceptés"));
				break;

			case 'paymentMethodDefault' :
				// En pastilles comme les moyens acceptés, un rond pour un seul choix. Tous les moyens que la
				// structure encaisse sont rendus, et `contractPayment.js` ne montre que ceux qui sont cochés
				// plus haut, la rangée entière avec deux moyens cochés au moins, sous l'échéancier seulement.
				$d->field = function(\util\FormUi $form, Contract $e): string {

					$values = [];

					foreach($e['cPaymentMethodAvailable'] as $eMethod) {
						$values[$eMethod['id']] = \payment\MethodUi::getName($eMethod);
					}

					return '<div class="util-filter-options-field">'.$form->radios('paymentMethodDefault', $values, $e['eMethodDefault']->empty() ? NULL : $e['eMethodDefault']['id'], ['required' => TRUE]).'</div>';

				};
				$d->group = fn(Contract $e) => $e->asksPaymentMethodDefault() ? [] : ['class' => 'hide'];
				break;

			case 'paymentCheckOrder' :
				$d->group = fn(Contract $e) => $e->asksPaymentCheckOrder() ? [] : ['class' => 'hide'];
				break;

			case 'paymentIban' :
				$d->group = fn(Contract $e) => $e->asksPaymentTransfer() ? [] : ['class' => 'hide'];
				break;

			case 'paymentTransferLabel' :
				$d->append = s("+ NOM Prénom");
				$d->group = fn(Contract $e) => $e->asksPaymentTransfer() ? [] : ['class' => 'hide'];
				break;

		}

		return $d;

	}

}
?>
