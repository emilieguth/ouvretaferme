<?php
namespace amap;

class ProducerUi {

	public function __construct() {
		\Asset::css('amap', 'producer.css');
	}

	/**
	 * Le titre « À traiter » de l'accueil AMAP du producteur, avec le nombre de réponses qu'on attend de
	 * lui, toutes origines comprises (planche glacon-9 thème 9). Rien quand il n'y en a aucune.
	 */
	public static function getTodoTitle(int $todo): string {

		if($todo === 0) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("À traiter").' '.\main\DesignUi::getCounter($todo, 'solid'));

		return $h;

	}

	public static function urlSheet(Producer $eProducer): string {
		return \structure\StructureUi::urlAmapProducers($eProducer['amap']).'/'.$eProducer['id'];
	}

	public static function urlInvite(\structure\Structure $eStructure, \structure\Role $eRole, string $origin = 'producer'): string {
		return '/structure/invite:createMember?structure='.$eStructure['id'].'&memberRole='.$eRole['id'].'&origin='.$origin;
	}

	/**
	 * Le titre est le nom du menu qui mène à la page : Producteurs au bureau, où la page ouverte se lit
	 * dans les onglets de tête, et « Mes producteurs » pour le référent hors du bureau.
	 *
	 * Une liste vide porte « Inviter un producteur » dans son bloc (`getEmpty()`), donc pas en tête ;
	 * la vue des invitations (`$invites`) n'a pas ce bloc et le garde en tête.
	 */
	public function getTitle(\structure\Structure $eStructure, \Collection $cProducer, \structure\Role $eRole, bool $bureau = TRUE, int $level = 1, bool $invites = FALSE, bool $help = FALSE): string {

		$title = $bureau ? s("Producteurs") : s("Mes producteurs");
		$tools = HelpUi::getButton($bureau ? 'producers' : 'referent-space', $help);

		if(
			$bureau === FALSE or
			($cProducer->empty() and $invites === FALSE)
		) {
			return \main\DesignUi::getPageHeader($title, tools: $tools, level: $level);
		}

		return \main\DesignUi::getPageHeader(
			$title,
			tools: $tools,
			create: $this->getInviteButton($eStructure, $eRole),
			level: $level
		);

	}

	/**
	 * Une AMAP pleine (`ProducerLib::isFull()`) garde le bouton, fermé, et `getFull()` dit pourquoi.
	 */
	protected function getInviteButton(\structure\Structure $eStructure, \structure\Role $eRole): string {

		if($eStructure['inviteCreate'] === FALSE) {
			return '';
		}

		if($eStructure['inviteFull']) {
			return '<a class="btn btn-secondary disabled">'.\main\DesignUi::getActionLabel('person-plus', s("Inviter un producteur")).'</a>';
		}

		return \main\DesignUi::getCreateButton(self::urlInvite($eStructure, $eRole), s("Inviter un producteur"), 'person-plus');

	}

	public function getFull(\structure\Structure $eStructure): string {

		if(
			$eStructure['inviteCreate'] === FALSE or
			$eStructure['inviteFull'] === FALSE
		) {
			return '';
		}

		return \main\DesignUi::getCallout('info', s("L'AMAP accueille déjà {value} producteurs, le plus grand nombre possible. Retirez-en un pour en inviter ou en réactiver un autre.", \shop\ShopSetting::PRODUCERS_MAX));

	}

	public static function urlListByStatus(\structure\Structure $eStructure, string $status): string {
		return \structure\StructureUi::urlAmapProducers($eStructure).($status === Producer::ACTIVE ? '' : '?status='.$status);
	}

	public static function urlInvites(\structure\Structure $eStructure): string {
		return \structure\StructureUi::urlAmapProducers($eStructure).'?invites=1';
	}

	/**
	 * Les deux états de la liste puis les invitations, sur la forme de `SubscriptionPaymentUi::getAmapFilters()`,
	 * que la vue pose en tête de l'écran (`mainFilter`). « Anciens » et « Invitations » ne paraissent
	 * que s'ils ont quelque chose à montrer, et le filtre entier se tait sans l'un ni l'autre : une AMAP dont
	 * personne n'est parti n'a pas à porter le mot « retiré » sur son écran. Le compteur des invitations
	 * (`$invitesWaiting`) est celui des invitations qui attendent encore quelqu'un, que la page lit comme le
	 * tableau de bord et la mise en route.
	 */
	public function getFilters(\structure\Structure $eStructure, array $counts, string $status, \Collection $cInvite = new \Collection(), \Collection $cInviteFinished = new \Collection(), int $invitesWaiting = 0, bool $invites = FALSE): string {

		$archived = ($counts[Producer::ARCHIVED] > 0);
		$invited = ($cInvite->notEmpty() or $cInviteFinished->notEmpty());

		if($archived === FALSE and $invited === FALSE) {
			return '';
		}

		$h = \main\DesignUi::getFilterOption(s("En activité"), ['href' => self::urlListByStatus($eStructure, Producer::ACTIVE)], ($invites === FALSE and $status === Producer::ACTIVE), (string)$counts[Producer::ACTIVE]);

		if($archived) {
			$h .= \main\DesignUi::getFilterOption(s("Anciens"), ['href' => self::urlListByStatus($eStructure, Producer::ARCHIVED)], ($invites === FALSE and $status === Producer::ARCHIVED), (string)$counts[Producer::ARCHIVED]);
		}

		if($invited) {
			$h .= \main\DesignUi::getFilterOption(s("Invitations"), ['href' => self::urlInvites($eStructure)], $invites, $invitesWaiting > 0 ? (string)$invitesWaiting : NULL);
		}

		return \main\DesignUi::getFilterOptions($h);

	}

	public function getList(\structure\Structure $eStructure, \Collection $cProducer, \structure\Role $eRole, string $status = Producer::ACTIVE, bool $withoutTitle = FALSE, bool $bureau = TRUE): string {

		if($cProducer->empty()) {
			return ($bureau and $status === Producer::ACTIVE) ? $this->getEmpty($eStructure, $eRole) : '';
		}

		// ⚠️ La vue du bureau passe toujours `$withoutTitle` : le filtre nomme déjà les listes et porte
		// leurs comptes, et les invitations ont leur propre vue. Le titre reste pour l'appelant qui le
		// demande, aujourd'hui le test de la liste (`Producer.t.php`). La liste du référent n'en a
		// jamais : la tête de la page dit déjà « Mes producteurs ».
		$h = ($bureau === FALSE or $withoutTitle) ? '' : '<h3>'.s("Les producteurs de l'AMAP").' '.\main\DesignUi::getCounter($cProducer->count()).'</h3>';

		// Deux colonnes au milieu de la ligne, sur les pistes de `amap-producers-referents`. Au bureau, sur
		// la liste active, les référents et les dates tenues : un producteur retiré n'a plus de référent.
		// Pour le référent, qui sait déjà qu'il suit chaque ligne de sa liste, ceux qui le suivent avec
		// lui et les contrats du producteur (`ReferentLib::fillFollowed()`, `ContractLib::fillPublishedByProducers()`).
		$referents = ($bureau and $status === Producer::ACTIVE);
		$followed = ($bureau === FALSE);

		// La colonne des gestes ne s'écrit que là où il y en a : une colonne vide sur toute la hauteur
		// d'un tableau se lit comme une donnée manquante. Au bureau, la roue ; pour le référent,
		// « Inscrire un adhérent » et « Ouvrir un contrat » quand un producteur au moins porte l'un des deux.
		$gestures = ($bureau or $cProducer->contains(fn(Producer $eProducer) => ($eProducer['prepare'] or $eProducer['cContractEnroll']->notEmpty())));

		// La même forme que la liste des adhérents (`CustomerUi::getList()`) : une grille dont les
		// colonnes facultatives se posent par une classe chacune, que la feuille traduit en pistes.
		$since = match($status) {
			Producer::ACTIVE => s("Depuis le"),
			Producer::ARCHIVED => s("Rattaché le")
		};
		$h .= '<div class="util-table util-table-even amap-producers'.(($referents or $followed) ? ' amap-producers-referents' : '').($gestures ? ' amap-producers-actions' : '').' util-table-stack util-table-stack-compact util-list-cards">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Producteur").'</div>';
				if($referents) {
					$h .= '<div>'.s("Référents").'</div>';
					$h .= '<div>'.s("Livre").'</div>';
				} else if($followed) {
					$h .= '<div>'.s("Avec").'</div>';
					$h .= '<div>'.s("Contrats").'</div>';
				}
				$h .= '<div>'.$since.'</div>';
				if($gestures) {
					$h .= '<div></div>';
				}
			$h .= '</div>';

			foreach($cProducer as $eProducer) {

				$eStructureProducer = $eProducer['producer'];

				// Un retiré n'a pas de fiche (`ProducerLib::getByAmapAndId()`) et « Réactiver » reste son
				// geste : sa ligne ne s'ouvre pas, y compris dans la liste active, où il paraît tant qu'il
				// livre encore ses souscriptions.
				$open = ($eProducer['status'] === Producer::ACTIVE);

				$h .= '<div class="util-table-row'.($open ? ' util-table-row-open' : '').'">';
					$h .= '<div class="amap-producers-logo util-table-stack-lead-cell">'.self::getLogo($eStructureProducer).'</div>';
					$h .= '<div class="amap-producers-name">';
						if($open) {
							$h .= '<a href="'.self::urlSheet($eProducer).'"><b>'.encode($eStructureProducer['name']).'</b></a>';
						} else {
							$h .= '<b>'.encode($eStructureProducer['name']).'</b>';
						}
						if($eStructureProducer['legalCity'] !== NULL) {
							$h .= '<div class="util-annotation">'.encode($eStructureProducer['legalCity']).'</div>';
						}
						// Dans la liste active, la ligne dit aussi qu'il est parti : l'onglet ne le dit pas pour lui.
						if($eProducer['status'] === Producer::ARCHIVED and $eProducer['deliveringUntil'] !== NULL) {
							$h .= '<div class="font-sm">'.match($status) {
								Producer::ACTIVE => s("Ancien producteur, livre encore jusqu'au {value}", \util\DateUi::numeric($eProducer['deliveringUntil'])),
								Producer::ARCHIVED => s("Livre encore jusqu'au {value}", \util\DateUi::numeric($eProducer['deliveringUntil']))
							}.'</div>';
						}
						if($bureau) {
							$refusal = self::getRestoreClosedSentence($eProducer);
							if($refusal !== NULL) {
								$h .= '<div class="font-sm">'.$refusal.'</div>';
							}
						}
					$h .= '</div>';
					if($referents) {
						// Sur la ligne courte, « Référents » suivi d'un tiret n'apprend rien : la cellule vide ne s'y écrit pas.
						$h .= '<div data-label="'.s("Référents").'"'.($eProducer['cReferent']->empty() ? ' class="hide-sm-down"' : '').'>';
							$h .= $this->getReferents($eProducer['cReferent']);
						$h .= '</div>';
						$h .= '<div data-label="'.s("Livre").'">'.self::getHolds($eProducer).'</div>';
					} else if($followed) {
						// Vide, la cellule dit qu'il suit seul le producteur : sans tiret, qui se lirait comme un référent manquant.
						// Sur la ligne courte, elle ne s'écrit pas.
						$h .= '<div data-label="'.s("Avec").'"'.($eProducer['cReferent']->empty() ? ' class="hide-sm-down"' : '').'>';
							$h .= $eProducer['cReferent']->empty() ? '' : $this->getReferents($eProducer['cReferent']);
						$h .= '</div>';
						$contracts = $this->getContractsFollowed($eStructure, $eProducer);
						$h .= '<div data-label="'.s("Contrats").'"'.($contracts === '' ? ' class="hide-sm-down"' : '').'>'.$contracts.'</div>';
					}
					if($open) {
						// Le chevron n'a pas de jumeau : au bureau, le nom ouvre la même fiche. Le CSS ne peut pas le tirer de ce lien,
						// `util-table-row-open` couvre le rang depuis `.util-table-stack-action > a`.
						// Il précède les cellules de fin, la date et les gestes : la dernière porte la marge de bord du tableau.
						$h .= '<div class="hide-md-up util-table-stack-action"><a href="'.self::urlSheet($eProducer).'">'.\Asset::icon('chevron-right').'</a></div>';
					}
					// Pour le référent, la date de sa désignation : depuis quand il suit le producteur.
					$h .= '<div data-label="'.$since.'">'.\util\DateUi::numeric($followed ? $eProducer['eReferent']['createdAt'] : $eProducer['createdAt'], \util\DateUi::DATE).'</div>';
					if($bureau) {
						$h .= '<div class="amap-producers-gesture text-end '.($open ? 'hide-sm-down' : 'util-table-stack-action').'">'.$this->getLineActions($eProducer).'</div>';
					} else if($gestures) {
						$h .= '<div class="amap-producers-gesture text-end">';
							$h .= $this->getEnroll($eProducer['cContractEnroll']);
							if($eProducer['prepare']) {
								$h .= '<a href="'.ContractUi::urlCreate($eStructure, $eProducer).'" class="btn btn-sm btn-outline-primary">'.s("Ouvrir un contrat").'</a>';
							}
						$h .= '</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Inscrire un adhérent » sur la ligne d'un référent, vers l'inscription du collectif. Plusieurs
	 * contrats où inscrire ne font qu'un bouton, qui ouvre la liste de leurs noms : un bouton par contrat
	 * porterait le même verbe deux fois sans dire lequel.
	 */
	protected function getEnroll(\Collection $cContractEnroll): string {

		if($cContractEnroll->empty()) {
			return '';
		}

		$label = \Asset::icon('person-plus').' '.s("Inscrire un adhérent");

		if($cContractEnroll->count() === 1) {
			return '<a href="'.SubscriptionUi::urlEnrollCollective($cContractEnroll->first()).'" class="btn btn-sm btn-outline-primary">'.$label.'</a> ';
		}

		$h = '<a data-dropdown="bottom-end" class="btn btn-sm btn-outline-primary dropdown-toggle">'.$label.'</a> ';
		$h .= '<div class="dropdown-list">';
			foreach($cContractEnroll as $eContract) {
				$h .= '<a href="'.SubscriptionUi::urlEnrollCollective($eContract).'" class="dropdown-item">'.encode($eContract['name']).'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les contrats d'un producteur sur la liste du référent, puis ses brouillons en badge, qui mène au
	 * brouillon seul ou à la liste des contrats. Un contrat publié en cours ou à venir se nomme avec ce
	 * qu'il laisse au référent ; plusieurs se comptent, leurs noms sont dans « Inscrire un adhérent ».
	 */
	protected function getContractsFollowed(\structure\Structure $eStructure, Producer $eProducer): string {

		$values = [];

		$cContractPublished = $eProducer['cContractPublished'];

		if($cContractPublished->count() === 1) {
			$values[] = self::getContractFollowed($eProducer, $cContractPublished->first());
		} else if($cContractPublished->count() > 1) {
			$values[] = s("{value} en cours et à venir", $cContractPublished->count());
		}

		$drafts = $eProducer['cContractDraft']->count();

		if($drafts > 0) {
			$url = ($drafts === 1) ? ContractUi::urlContract($eStructure, $eProducer['cContractDraft']->first()) : ContractUi::url($eStructure, $eProducer);
			$values[] = '<a href="'.$url.'" class="badge badge-draft badge-dot">'.p("{value} brouillon", "{value} brouillons", $drafts).'</a>';
		}

		return implode(' ', $values);

	}

	/**
	 * Le nom du contrat et ses places. Un contrat au-delà de ses places en a un nombre négatif de
	 * restantes : il se dit complet, qu'on y inscrive ou non.
	 */
	protected static function getContractFollowed(Producer $eProducer, Contract $eContract): string {

		if($eContract['places'] !== NULL and $eContract['placesLeft'] <= 0) {
			$state = s("complet");
		} else if($eProducer['cContractEnroll']->offsetExists($eContract['id'])) {

			$state = ($eContract['places'] === NULL)
				? s("inscriptions ouvertes")
				: p("{value} place restante sur {places}", "{value} places restantes sur {places}", $eContract['placesLeft'], ['places' => $eContract['places']]);

		} else {
			$state = s("inscriptions closes");
		}

		return s("{contract}, {state}", ['contract' => encode($eContract['name']), 'state' => $state]);

	}

	protected function getReferents(\Collection $cReferent): string {

		if($cReferent->empty()) {
			return \util\TextUi::none();
		}

		$h = '<div class="amap-producer-referents">';
			$h .= implode('', $cReferent->makeArray(fn(Referent $eReferent) => '<div>'.ReferentUi::getName($eReferent).'</div>'));
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste d'une ligne : la roue pour un producteur actif, le bouton « Réactiver » pour un retiré,
	 * qu'il paraisse dans l'onglet des anciens ou dans la liste active tant qu'il livre encore.
	 *
	 * La réactivation reste un bouton direct, sans panneau (R1, validé sur la planche C4 bis) : elle est
	 * le seul geste d'une ligne retirée, et il se défait par celui d'en face.
	 *
	 * Tant que la structure du producteur est incomplète, ou que l'AMAP est pleine, le bouton reste,
	 * fermé (`getRestoreClosedRefusal()`).
	 */
	protected function getLineActions(Producer $eProducer): string {

		if($eProducer->assertRestore()) {
			return '<a data-ajax="/amap/producer:doRestore" post-id="'.$eProducer['id'].'" class="btn btn-outline-primary">'.s("Réactiver").'</a>';
		}

		if(self::getRestoreClosedRefusal($eProducer) !== NULL) {
			return '<span class="btn btn-outline-primary disabled">'.s("Réactiver").'</span>';
		}

		return $this->getUpdate($eProducer);

	}

	/**
	 * Le refus qui ferme « Réactiver » sur la ligne de ce retiré, celui que `Producer::getRestoreRefusal()`
	 * rend en premier, ou `NULL` quand la ligne n'a pas de « Réactiver » à fermer. Le bouton fermé et la
	 * phrase sous le nom lisent cette seule méthode, pour ne jamais se contredire.
	 */
	public static function getRestoreClosedRefusal(Producer $eProducer): ?string {

		if(
			$eProducer->assertAll() === FALSE or
			$eProducer->canRestore() === FALSE
		) {
			return NULL;
		}

		$refusal = $eProducer->getRestoreRefusal();

		return match($refusal) {
			Producer::RESTORE_REFUSED_LEGAL, Producer::RESTORE_REFUSED_FULL => $refusal,
			Producer::RESTORE_REFUSED_STATUS, Producer::RESTORE_REFUSED_CLOSED, NULL => NULL
		};

	}

	/**
	 * Ce que la ligne dit sous le nom quand « Réactiver » y est fermé, dans les mots du refus de
	 * `ProducerLib::restore()`. Une AMAP pleine ne se dit pas sur la ligne : le bloc de `getFull()`
	 * la dit une fois, en tête de la liste.
	 */
	public static function getRestoreClosedSentence(Producer $eProducer): ?string {

		return match(self::getRestoreClosedRefusal($eProducer)) {
			Producer::RESTORE_REFUSED_LEGAL => AlertUi::getError('Producer::restoreLegal'),
			Producer::RESTORE_REFUSED_FULL, NULL => NULL
		};

	}

	/**
	 * La roue d'un producteur, la même sur la ligne de la liste et sur sa fiche.
	 *
	 * Chaque entrée ne paraît que si l'action qu'elle ouvre l'accepte, sinon l'écran proposerait un
	 * geste que l'action refuserait.
	 */
	public function getUpdate(Producer $eProducer): string {

		$canUpdate = $eProducer->assertUpdate();
		$canReferent = new Referent(['producer' => $eProducer])->assertCreate();
		$canArchive = $eProducer->assertArchive();

		if($canUpdate === FALSE and $canReferent === FALSE and $canArchive === FALSE) {
			return '';
		}

		$items = '';

		if($canUpdate) {
			$items .= '<a href="'.self::urlUpdate($eProducer).'" class="dropdown-item">'.s("Modifier la présentation").'</a>';
		}

		if($canReferent) {
			$items .= '<a href="'.ReferentUi::urlCreate($eProducer).'" class="dropdown-item">'.s("Ajouter un référent").'</a>';
		}

		// La zone de danger de `selling\CustomerUi::getUpdate()`. Son trait ne sépare que d'une entrée
		// qui la précède : sous le seul titre, qui porte déjà sa bordure (`lime.css:531-535`), il se
		// doublerait.
		if($canArchive) {

			if($canUpdate or $canReferent) {
				$items .= '<div class="dropdown-divider"></div>';
			}

			$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';

			// « de l'AMAP » et non « ce producteur » : le titre du menu nomme déjà le producteur.
			$items .= '<a href="'.self::urlArchive($eProducer).'" class="dropdown-item">'.s("Sortir de l'AMAP").'</a>';

		}

		return \main\DesignUi::getGear($items, encode($eProducer['producer']['name']));

	}

	/**
	 * Combien de distributions à venir ce producteur livre.
	 *
	 * Le nombre reste à toutes les largeurs, seul le mot cède sous 575 px : c'est la donnée, et la
	 * colonne la nomme déjà (arbitrage du 2026-09-21).
	 */
	protected static function getHolds(Producer $eProducer): string {

		$eProducer->expects(['holds']);

		$holds = $eProducer['holds'];

		// `util-unit` porte le `white-space: nowrap` sur le conteneur : il enveloppe donc le nombre
		// **et** le mot, sinon la coupure reste entre les deux.
		$h = '<span class="util-unit">';
			$h .= '<b>'.$holds.'</b>';
			$h .= ' <span class="util-annotation">'.p("distribution", "distributions", $holds).'</span>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * Les producteurs qu'un membre de l'AMAP tient (`cProducer`, posé par `ProducerLib::fillMembers()`),
	 * logo et nom, dans la liste de l'équipe.
	 */
	public static function getMemberProducers(\structure\Member $eMember): array {

		$entries = [];

		foreach($eMember['cProducer'] as $eProducer) {
			$entries[] = self::getLogo($eProducer['producer']).'<div>'.encode($eProducer['producer']['name']).'</div>';
		}

		return $entries;

	}

	/**
	 * Le logo d'un producteur dans une pastille de taille fixe, quelle que soit la forme du logo : dans
	 * une liste, chaque nom part ainsi du même retrait, et une rangée de pastilles sans nom se lit
	 * encore producteur par producteur.
	 */
	public static function getLogo(\structure\Structure $eStructure): string {

		// Une taille en lettres fait remplir la pastille au logo (`MediaUi::getSquareCss()`) et retient le
		// plus petit format servi, celui de 64 px.
		return '<div class="util-icon util-icon-round util-icon-sm util-icon-logo">'.\structure\StructureUi::getLogo($eStructure, 's').'</div>';

	}

	/**
	 * Un producteur en vignette, médaillon et nom. `$tag` et `$attributes` font de la vignette un titre
	 * ou un lien ; `$strong` met le nom en avant dans une liste.
	 */
	public static function getVignette(\structure\Structure $eStructureProducer, string $tag = 'span', array $attributes = [], bool $strong = FALSE): string {

		$name = encode($eStructureProducer['name']);

		return \main\DesignUi::getVignette($tag, self::getLogo($eStructureProducer), $strong ? '<b>'.$name.'</b>' : '<span>'.$name.'</span>', attributes: $attributes);

	}

	/**
	 * Un producteur de l'AMAP en vignette, en lien vers sa fiche, là où le bureau le nomme dans une liste :
	 * les référents, les producteurs sans date du tableau de bord.
	 */
	public static function getSheetVignette(Producer $eProducer, bool $strong = FALSE, array $attributes = []): string {
		return self::getVignette($eProducer['producer'], 'a', ['href' => self::urlSheet($eProducer)] + $attributes, $strong);
	}

	/**
	 * Des producteurs en vignettes, médaillon et nom, à la suite. `$lead` se pose devant la première
	 * vignette, sur la même ligne qu'elles.
	 *
	 * @param \structure\Structure[] $producers
	 */
	public static function getVignettes(array $producers, string $lead = ''): string {

		$h = '<span class="util-vignettes">';

			$h .= $lead;

			foreach($producers as $eStructureProducer) {
				$h .= self::getVignette($eStructureProducer);
			}

		$h .= '</span>';

		return $h;

	}

	protected function getEmpty(\structure\Structure $eStructure, \structure\Role $eRole): string {

		$eStructure->expects(['inviteCreate', 'producersFormer']);

		$buttons = '';

		if($eStructure['inviteCreate']) {
			$buttons = '<a href="'.self::urlInvite($eStructure, $eRole).'" class="btn btn-primary">'.s("Inviter un producteur").'</a>';
		}

		$text = s("Invitez ceux qui la livrent : chacun ouvrira ses contrats depuis sa propre structure, et vous verrez ici ce qu'il propose et qui le suit.");

		// Une AMAP dont tous les producteurs sont partis a une action à faire : le bloc prend la teinte
		// des autres actions à faire de l'AMAP (`DistributionUi::getHeldAdded()`), et non le vert, réservé
		// à ce qui n'attend aucun geste (décidé le 2026-11-24).
		if($eStructure['producersFormer'] and $buttons !== '') {

			$h = '<div class="util-block-todo">';
				$h .= '<div class="util-block-info-text">';
					$h .= '<div class="util-block-info-title">'.s("Plus aucun producteur ne livre l'AMAP").'</div>';
					$h .= '<div class="util-block-info-help">'.$text.'</div>';
				$h .= '</div>';
				$h .= '<div class="util-block-info-actions">'.$buttons.'</div>';
			$h .= '</div>';

			return $h;

		}

		// « encore » ne se dit qu'à une AMAP qui n'a jamais eu de producteur.
		return \main\DesignUi::getBlockEmpty(
			$eStructure['producersFormer'] ? s("Plus aucun producteur ne livre l'AMAP") : s("Aucun producteur ne livre encore l'AMAP"),
			$text,
			$buttons,
			cta: ($buttons !== '')
		);

	}

	public static function urlArchive(Producer $eProducer): string {
		return '/amap/producer:archive?id='.$eProducer['id'];
	}

	/**
	 * La tête de la fiche : le logo et le nom de la structure productrice, le retour et la roue. Sa
	 * commune et son ancienneté ouvrent la fiche (`getSheet()`), comme sur toute fiche d'un groupe. La
	 * bannière du profil public n'y est pas : la bande de l'AMAP porte déjà la tête, et deux bandes
	 * empilées nommeraient deux fois la même structure (Q1, le 23/10).
	 *
	 * Le retour mène à la liste des producteurs du collectif.
	 */
	public function getSheetHeader(Producer $eProducer, int $level = 1): string {

		$eStructureProducer = $eProducer['producer'];

		$logo = '<div class="util-masthead-logo">'.\structure\StructureUi::getLogo($eStructureProducer, 'm').'</div>';

		return \main\DesignUi::getPageHeader(
			encode($eStructureProducer['name']),
			logo: $logo,
			back: \structure\StructureUi::urlAmapProducers($eProducer['amap']),
			settings: $this->getUpdate($eProducer),
			backLabel: s("Producteurs"),
			level: $level
		);

	}

	/**
	 * La commune, l'année de création et le site de la structure productrice, quand elle les a renseignés, puis
	 * les référents du producteur et la gestion de ses contrats par l'AMAP.
	 */
	protected function getIdentity(Producer $eProducer, \Collection $cReferent): string {

		$eStructureProducer = $eProducer['producer'];

		$items = '';

		if($eStructureProducer['legalCity'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Commune"), encode($eStructureProducer['legalCity']));
		}

		if($eStructureProducer['startedAt'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Création"), (string)$eStructureProducer['startedAt']);
		}

		if($eStructureProducer['url'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Site internet"), $this->getWebsite($eStructureProducer));
		}

		$items .= new ReferentUi()->getRecordItems($cReferent);

		$items .= \main\DesignUi::getRecordItem(s("Gestion en son nom"), self::getManageValue($eProducer));

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', class: 'mb-2');

	}

	public function getSheet(Producer $eProducer, \Collection $cReferent, \Collection $cDistributionHeld, array $months): string {

		$eStructureProducer = $eProducer['producer'];

		$h = $this->getIdentity($eProducer, $cReferent);

		$h .= new ContractUi()->getSheetBlock($eProducer, $cDistributionHeld);

		$h .= new DistributionUi()->getHeldBlock($eProducer, $cDistributionHeld, $months);

		// La présentation ferme la fiche : elle s'écrit une fois, quand les contrats, les référents et les dates se consultent à chaque visite.
		$h .= \main\DesignUi::getTitle('h3', s("Présentation"), class: 'mt-2');

		// La description que la structure productrice écrit d'elle-même, puis la présentation que l'AMAP écrit pour ses adhérents.
		// Avec deux textes sous le même titre, chacun porte son auteur : sans lui, la présentation absente de l'AMAP
		// démentirait le texte lu juste au-dessus.
		if($eStructureProducer['description'] !== NULL) {
			$h .= '<div class="util-label mb-1">'.s("Le producteur").'</div>';
			$h .= '<div class="amap-producer-description mb-2">'.new \editor\EditorUi()->value($eStructureProducer['description']).'</div>';
			$h .= '<div class="util-label mb-1">'.s("L'AMAP").'</div>';
		}

		if($eProducer['description'] === NULL) {

			// Un référent lit la même fiche que le bureau et n'y écrit pas. Ce n'est pas le bouton seul
			// qui part : la phrase est une consigne de rédaction adressée à qui rédige, et le constat
			// reste seul pour qui ne rédige pas.
			if($eProducer->assertUpdate()) {
				$h .= \main\DesignUi::getBlockEmpty(
					s("L'AMAP n'a pas encore présenté ce producteur"),
					s("Quelques lignes sur ce qu'il livre, son rythme, ce qu'il faut savoir avant de souscrire."),
					'<a href="'.self::urlUpdate($eProducer).'" class="btn btn-primary">'.s("Écrire la présentation").'</a>'
				);
			} else {
				$h .= \main\DesignUi::getBlockEmpty(s("L'AMAP n'a pas encore présenté ce producteur"));
			}

		} else {

			$h .= '<div class="util-block">';
				$h .= '<div class="amap-producer-description">'.new \editor\EditorUi()->value($eProducer['description']).'</div>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les règles de retrait sur l'onglet Paramètres d'un contrat lu par le collectif : la même lecture
	 * que côté ferme, sans le bouton qui mène à l'écran de la ferme, que ni le bureau ni le référent
	 * n'ouvrent.
	 */
	public static function getDeliveryInheritedByAmap(Producer $eProducer, bool $absences = TRUE): string {

		$h = '<div class="util-block-info">';
			$h .= '<h4>'.s("Le producteur a fait ces choix pour tous ses contrats dans cette AMAP").'</h4>';
			$h .= self::getDeliveryValues($eProducer, $absences);
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'onglet Paramétrage de la ferme dans cette AMAP : ce qu'elle règle pour tous ses contrats ici, une
	 * rangée par réglage, chacun appliqué au geste, sans panneau (planche validée le 2026-11-23). Les
	 * règles de retrait étaient des colonnes de chaque contrat et sont une réponse par AMAP : l'adhérent
	 * qui prend deux contrats d'une même ferme n'y lit pas deux règles d'absence.
	 *
	 * Seule la ferme qui livre les écrit (`canUpdateDelivery()` et ses voisines, une même garde) : qui ne
	 * le peut pas lit les rangées verrouillées, et leur raison une seule fois sous le titre.
	 */
	public function getSettings(\structure\Structure $eStructureProducer, Producer $eProducer): string {

		// La demande du bureau en tête de l'onglet, où mène le lien de son courriel.
		$h = self::getManageRequest($eProducer);

		$h .= \main\DesignUi::getTitle(NULL, '<h3 id="'.self::getDeliveryBlockId($eProducer).'">'.s("Vos paramètres dans cette AMAP").'</h3>', class: 'mt-2');

		if($eProducer->assertUpdateDelivery() === FALSE) {
			$h .= \main\DesignUi::getCallout(
				'info',
				$eProducer->canUpdateDelivery()
					? s("Vous ne livrez plus cette AMAP.")
					: s("Seuls les administrateurs de {value} peuvent changer ces paramètres.", encode($eStructureProducer['name']))
			);
		}

		$h .= '<div class="util-cards util-cards-1">';
			$h .= \main\DesignUi::getDeckFold(
				self::getAbsenceRow($eProducer, Producer::CUSTOMER).
				self::getAbsenceRow($eProducer, Producer::REFERENT).
				self::getContentAnnouncedRow($eProducer).
				self::getEmailRow($eStructureProducer, $eProducer).
				self::getManageRow($eProducer)
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un membre de qui pose une absence, par son interrupteur : il poste le seul membre qu'il porte, sous
	 * le nom que `ProducerLib::updateAbsence()` traduit, et la ligne en base garde l'autre.
	 */
	public static function getAbsenceRow(Producer $eProducer, int $bit): string {

		$update = $eProducer->assertUpdateDelivery();
		$on = $eProducer['absenceBy']->value($bit);

		$attributes = [
			'data-ajax' => '/amap/producer:doUpdateAbsence',
			'post-id' => $eProducer['id'],
			'post-by' => self::getAbsenceName($bit),
			'post-value' => $on ? 0 : 1,
			'disabled' => ($update === FALSE)
		];

		$h = '<div class="util-deck-row" id="'.self::getAbsenceRowId($eProducer, $bit).'">';
			$h .= '<div class="util-deck-row-name">';
				$h .= self::p('absenceBy')->values[$bit];
				$h .= \util\FormUi::info(match($bit) {
					Producer::CUSTOMER => s("Jusqu'au délai de prévenance du contrat."),
					// Le référent pose toujours après le délai (`SubscriptionDistribution::canAbsent()`) :
					// l'interrupteur n'ouvre que l'avant, et la note le dit.
					Producer::REFERENT => s("Votre référent est l'adhérent que le bureau désigne pour vous suivre. Après le délai, il peut toujours poser une absence.")
				});
			$h .= '</div>';
			$h .= '<div class="util-deck-aside">'.\util\TextUi::switch($attributes, $on, textOn: s("Oui"), textOff: s("Non")).'</div>';
		$h .= '</div>';

		return $h;

	}

	protected static function getAbsenceName(int $bit): string {

		return match($bit) {
			Producer::CUSTOMER => 'customer',
			Producer::REFERENT => 'referent'
		};

	}

	public static function getAbsenceRowId(Producer $eProducer, int $bit): string {
		return 'amap-producer-absence-'.self::getAbsenceName($bit).'-'.$eProducer['id'];
	}

	/**
	 * Le délai d'annonce du contenu, saisi sur place sous son libellé et non à droite comme les
	 * interrupteurs : `util-deck-aside` est borné à 45 % de la rangée, et le champ et son unité en
	 * sortiraient au téléphone. Le refus du serveur s'écrit sous le champ, que `data-wrapper` désigne à
	 * `Lime.Alert.showErrors()`. Verrouillée, la rangée garde sa valeur sans « Modifier ».
	 */
	public static function getContentAnnouncedRow(Producer $eProducer): string {

		$value = self::getContentAnnouncedValue($eProducer);

		$h = '<div class="util-deck-row" id="'.self::getContentAnnouncedRowId($eProducer).'">';
			$h .= '<div class="util-deck-row-name">';
				$h .= s("Annoncer le contenu des livraisons aux adhérents");

				if($eProducer->assertUpdateDelivery()) {

					$form = new \util\FormUi();
					$box = self::getContentAnnouncedBoxId($eProducer);

					$h .= \util\FormUi::info(\main\QuickInlineUi::get(
						$box,
						$value.' '.\main\QuickInlineUi::action(s("Modifier")),
						'/amap/producer:doUpdateDelivery',
						['id' => $eProducer],
						'<div data-wrapper="contentAnnouncedDays">'.$form->dynamicField($eProducer, 'contentAnnouncedDays').'</div>'
					));
					$h .= \main\QuickInlineUi::linked($box, s("Sans nombre, les adhérents voient le contenu dès que vous l'écrivez. Un clic ailleurs referme le champ sans rien modifier."), class: 'form-info');

				} else {
					$h .= \util\FormUi::info($value);
				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public static function getContentAnnouncedRowId(Producer $eProducer): string {
		return 'amap-producer-content-'.$eProducer['id'];
	}

	public static function getContentAnnouncedBoxId(Producer $eProducer): string {
		return 'amap-producer-content-box-'.$eProducer['id'];
	}

	/**
	 * La copie des nouvelles souscriptions, envoyée à l'adresse de la structure : une question à laquelle on
	 * répond oui ou non et qui vaut tout de suite, un interrupteur comme les e-mails du formulaire
	 * d'adhésion pour le bureau (`ConfigurationUi::getFormEmailRow()`).
	 */
	public static function getEmailRow(\structure\Structure $eStructureProducer, Producer $eProducer): string {

		$update = $eProducer->assertUpdateEmail();

		$attributes = [
			'data-ajax' => '/amap/producer:doUpdateEmail',
			'post-id' => $eProducer['id'],
			// `post-email-subscription` et non `post-emailSubscription` : l'analyseur HTML abaisse les
			// noms d'attributs, et c'est le tiret que `Element.post()` (`lime.js`) remonte en majuscule.
			'post-email-subscription' => $eProducer['emailSubscription'] ? 0 : 1,
			'disabled' => ($update === FALSE)
		];

		$h = '<div class="util-deck-row" id="'.self::getEmailRowId($eProducer).'">';
			$h .= '<div class="util-deck-row-name">';
				$h .= self::p('emailSubscription')->label;
				if($eStructureProducer['legalEmail'] !== NULL) {
					$h .= \util\FormUi::info(s("Envoyé à {value}", encode($eStructureProducer['legalEmail'])));
				}
			$h .= '</div>';
			$h .= '<div class="util-deck-aside">'.\util\TextUi::switch($attributes, $eProducer['emailSubscription'], textOn: s("Oui"), textOff: s("Non")).'</div>';
		$h .= '</div>';

		return $h;

	}

	public static function getEmailRowId(Producer $eProducer): string {
		return 'amap-producer-email-'.$eProducer['id'];
	}

	/**
	 * Le même état, hérité, sur l'onglet Paramètres d'un contrat : ce que le contrat ne règle plus, et
	 * où cela se règle.
	 *
	 * Le libellé du bouton nomme la portée de ce qu'il ouvre, et rien de plus : la valeur est celle de
	 * cette ferme dans cette AMAP, donc celle de tous ses contrats ici, jamais celle de l'AMAP entière,
	 * où un autre producteur répond ce qu'il veut. Le titre ne nomme pas l'AMAP (décidé le 2026-11-23) :
	 * l'onglet est celui d'un contrat de cette AMAP, et le bouton dit déjà « dans cette AMAP ».
	 *
	 * `$absences` est faux sur un contrat qui n'a pas d'absence, la commande par date : la règle reste
	 * celle de la ferme dans l'AMAP, mais ce contrat ne la lit jamais.
	 */
	public static function getDeliveryInherited(Producer $eProducer, bool $absences = TRUE): string {

		$h = '<div class="util-block-info">';

			$h .= '<h4>'.s("Vos choix pour tous vos contrats").'</h4>';

			$h .= self::getDeliveryValues($eProducer, $absences);

			// `flex-buttons` plutôt que `util-buttons` : un bouton seul y prend la largeur de son
			// libellé, quand la grille de `util-buttons` le bornerait à une colonne et le replierait
			// même au bureau. Le socle interdit le retour à la ligne dans tout `.btn`, et `btn-wrap`
			// le rend à ce libellé long, qui se replie lorsque le bloc est plus étroit que lui.
			$h .= '<div class="flex-buttons mt-1">';
				$h .= '<a href="'.self::urlDelivery($eProducer['producer'], $eProducer).'" class="btn btn-outline-primary btn-wrap">'.s("Changer pour tous mes contrats dans cette AMAP").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'onglet des règles de retrait de cette ferme dans cette AMAP. Forme du package pour un écran
	 * enfant d'une AMAP (`ContractUi::url()`).
	 */
	public static function urlDelivery(\structure\Structure $eStructureProducer, Producer $eProducer): string {
		return ListUi::urlAmap($eStructureProducer, $eProducer).'/retrait';
	}

	// ⚠️ Un de ses appelants ne voyage pas avec le produit : un script de `page/configure/` l'appelle
	// en statique et reste hors du push, donc aucun test ni aucun patch ne verrait sa disparition, et
	// l'échec attendrait la prochaine recette.
	public static function getDeliveryBlockId(Producer $eProducer): string {
		return 'amap-producer-delivery-'.$eProducer['id'];
	}

	/**
	 * Les règles en lecture, une seule sur un contrat sans absence (`$absences`). Une valeur figée est
	 * du texte et non un contrôle désactivé, qui dirait « vous ne pouvez pas » là où l'écran annonce ce
	 * qui est réglé ailleurs.
	 */
	protected static function getDeliveryValues(Producer $eProducer, bool $absences = TRUE): string {

		// Chaque valeur est une phrase : au téléphone, son libellé passe au-dessus d'elle au lieu de la
		// serrer dans la moitié de la largeur qu'il lui laisse.
		$rule = fn(string $label, string $value) => '<div class="util-presentation-row"><dt>'.$label.'</dt><dd>'.$value.'</dd></div>';

		$h = '<dl class="util-presentation util-presentation-1">';

			// Un libellé sans « vous » : cette lecture sert aussi au bureau et au référent, pour qui
			// « vous » ne désignerait pas le producteur.
			if($absences) {
				$h .= $rule(s("Qui pose une absence"), self::getAbsenceByValue($eProducer));
			}

			$h .= $rule(self::p('contentAnnouncedDays')->label, self::getContentAnnouncedValue($eProducer));

		$h .= '</dl>';

		return $h;

	}

	protected static function getAbsenceByValue(Producer $eProducer): string {

		return match([$eProducer['absenceBy']->value(Producer::CUSTOMER), $eProducer['absenceBy']->value(Producer::REFERENT)]) {
			[FALSE, FALSE] => s("Le producteur avant le délai, le producteur et le référent après"),
			[TRUE, FALSE] => s("Le producteur et l'adhérent avant le délai, le producteur et le référent après"),
			[FALSE, TRUE] => s("Le producteur et le référent, avant le délai comme après"),
			[TRUE, TRUE] => s("Le producteur, l'adhérent et le référent avant le délai, le producteur et le référent après")
		};

	}

	protected static function getContentAnnouncedValue(Producer $eProducer): string {

		if($eProducer['contentAnnouncedDays'] === NULL) {
			return s("Dès que vous l'écrivez");
		}

		return p("{value} jour avant la distribution", "{value} jours avant la distribution", $eProducer['contentAnnouncedDays']);

	}

	/**
	 * La demande du bureau de gérer les contrats en son nom, dans la carte d'une invitation à livrer
	 * l'AMAP (`getInvitation()`), avec deux boutons de la taille de ceux d'une invitation
	 * (`InviteUi::getCheckButtons()`, qui sert un formulaire, quand la réponse part ici en un clic) : la
	 * carte dit ce que l'accord ouvre et comment le retirer, sans confirmation à franchir. Refuser enregistre sans
	 * motif, il n'y en a aucun à saisir. L'enveloppe reste vide hors d'une demande en cours, pour que la
	 * réponse la redessine à sa place.
	 */
	public static function getManageRequest(Producer $eProducer): string {

		$id = self::getManageRequestId($eProducer);

		if($eProducer['manage'] !== Producer::REQUESTED) {
			return '<div id="'.$id.'"></div>';
		}

		$eStructureAmap = $eProducer['amap'];
		$eUserRequester = $eProducer['manageRequestedBy'];

		$date = \util\DateUi::numeric($eProducer['manageRequestedAt'], \util\DateUi::DATE);

		$formula = $eUserRequester->empty()
			? s("Le {date}", ['date' => $date])
			: s("Le {date}, par {user}, du bureau", ['date' => $date, 'user' => $eUserRequester->getName()]);

		// Les produits vendus aux particuliers, sans pouvoir les modifier : `Contract::canCompose()` et
		// `ContractProductLib::getSellableProductsByContract()`.
		$lines = [
			s("Le bureau et vos référents dans l'AMAP pourront ajouter, modifier et retirer dans vos contrats les produits que vous vendez aux particuliers, sans pouvoir modifier ces produits."),
			s("Ils ne verront ni vos autres ventes, ni vos factures, ni votre comptabilité."),
			s("Vous pourrez retirer votre accord à tout moment, plus bas dans cet onglet, en passant « {label} » à Non.", ['label' => self::p('manage')->label])
		];

		$gesture = '';

		if($eProducer->assertUpdateManage()) {
			$gesture .= '<a data-ajax="/amap/producer:doUpdateManage" post-id="'.$eProducer['id'].'" post-manage="'.Producer::GRANTED.'" class="btn btn-lg btn-primary">'.s("Accepter la demande").'</a>';
			$gesture .= ' <a data-ajax="/amap/producer:doUpdateManage" post-id="'.$eProducer['id'].'" post-manage="'.Producer::REFUSED.'" class="btn btn-lg btn-outline-primary">'.s("Refuser").'</a>';
		}

		$h = '<div id="'.$id.'" class="mt-2">';
			$h .= \structure\InviteUi::getCard($eStructureAmap, encode($eStructureAmap['name']), s("Cette AMAP demande à gérer vos contrats en votre nom"), $lines, $gesture, formula: $formula);
		$h .= '</div>';

		return $h;

	}

	public static function getManageRequestId(Producer $eProducer): string {
		return 'amap-producer-manage-request-'.$eProducer['id'];
	}

	/**
	 * Ce que la ferme confie à l'AMAP : gérer ses contrats en son nom (`Contract::canCompose()`). La note dit la
	 * borne que l'interrupteur ne montre pas, les produits vendus aux particuliers, qu'ils ne modifient pas.
	 * L'interrupteur accorde depuis tout état, le lendemain d'un refus compris : le délai ne retient que le bureau.
	 */
	public static function getManageRow(Producer $eProducer): string {

		$granted = ($eProducer['manage'] === Producer::GRANTED);

		$attributes = [
			'data-ajax' => '/amap/producer:doUpdateManage',
			'post-id' => $eProducer['id'],
			'post-manage' => $granted ? Producer::NONE : Producer::GRANTED,
			'disabled' => ($eProducer->assertUpdateManage() === FALSE)
		];

		$h = '<div class="util-deck-row" id="'.self::getManageRowId($eProducer).'">';
			$h .= '<div class="util-deck-row-name">';
				$h .= self::p('manage')->label;
				$h .= \util\FormUi::info(s("Le bureau et vos référents gèrent vos contrats avec les produits que vous vendez aux particuliers, sans pouvoir modifier ces produits."));
				if($eProducer['manage'] === Producer::REFUSED) {
					$h .= \util\FormUi::info(s("Vous avez refusé la demande du {date}.", ['date' => \util\DateUi::numeric($eProducer['manageRequestedAt'], \util\DateUi::DATE)]));
				} else if($eProducer['manage'] === Producer::NONE and $eProducer['manageAnsweredAt'] !== NULL) {
					// Le retrait de la structure comme celui du bureau, que le courriel du retrait lui a dit.
					$date = \util\DateUi::numeric($eProducer['manageAnsweredAt'], \util\DateUi::DATE);
					$h .= \util\FormUi::info($eProducer['manageAnsweredBy']->empty()
						? s("Retirée le {date}.", ['date' => $date])
						: s("Retirée le {date} par {user}.", ['date' => $date, 'user' => $eProducer['manageAnsweredBy']->getName()]));
				}
			$h .= '</div>';
			$h .= '<div class="util-deck-aside">'.\util\TextUi::switch($attributes, $granted, textOn: s("Oui"), textOff: s("Non")).'</div>';
		$h .= '</div>';

		return $h;

	}

	public static function getManageRowId(Producer $eProducer): string {
		return 'amap-producer-manage-'.$eProducer['id'];
	}

	/**
	 * L'état de la gestion sur la fiche du bureau, avec sa date, puis ses gestes : retirer l'autorisation,
	 * relancer ou annuler la demande, la demander, ou la date à partir de laquelle la demande revient. Un
	 * référent lit l'état seul.
	 */
	protected static function getManageValue(Producer $eProducer): string {

		$h = match($eProducer['manage']) {
			Producer::GRANTED => s("Autorisée").($eProducer['manageAnsweredAt'] === NULL ? '' : ' <span class="util-annotation">'.s("depuis le {date}", ['date' => \util\DateUi::numeric($eProducer['manageAnsweredAt'], \util\DateUi::DATE)]).'</span>'),
			Producer::REQUESTED => s("Demandée le {date}", ['date' => \util\DateUi::numeric($eProducer['manageRequestedAt'], \util\DateUi::DATE)]).($eProducer['manageRequestedBy']->empty() ? '' : ' <span class="util-annotation">'.s("par {user}", ['user' => $eProducer['manageRequestedBy']->getName()]).'</span>'),
			Producer::REFUSED => s("Refusée le {date}", ['date' => \util\DateUi::numeric($eProducer['manageAnsweredAt'], \util\DateUi::DATE)]),
			Producer::NONE => ($eProducer['manageAnsweredAt'] === NULL)
				? s("Non demandée")
				: s("Retirée le {date}", ['date' => \util\DateUi::numeric($eProducer['manageAnsweredAt'], \util\DateUi::DATE)]).($eProducer['manageAnsweredBy']->empty() ? '' : ' <span class="util-annotation">'.s("par {user}", ['user' => $eProducer['manageAnsweredBy']->getName()]).'</span>')
		};

		$producer = encode($eProducer['producer']['name']);

		if($eProducer->assertRemoveManage()) {

			$confirm = s("Retirer l'autorisation de {producer} ? Le bureau et les référents ne pourront plus gérer ses contrats. Les contrats déjà publiés vont à leur terme. {producer} recevra un e-mail.", ['producer' => $producer]);

			$h .= ' <a data-ajax="/amap/producer:doRemoveManage" post-id="'.$eProducer['id'].'" class="btn btn-sm btn-outline-primary" data-confirm="'.$confirm.'">'.s("Retirer l'autorisation").'</a>';

		}

		if($eProducer->assertRemindManage() and $eProducer->isManageRequestedToday() === FALSE) {

			$confirm = s("{producer} recevra de nouveau l'e-mail de la demande.", ['producer' => $producer]);

			$h .= ' <a data-ajax="/amap/producer:doRemindManage" post-id="'.$eProducer['id'].'" class="btn btn-sm btn-outline-primary" data-confirm="'.$confirm.'">'.s("Relancer").'</a>';

		}

		if($eProducer->assertCancelManage()) {

			$confirm = s("Annuler la demande faite à {producer} ? Une nouvelle demande sera possible à partir du {date}.", ['producer' => $producer, 'date' => \util\DateUi::numeric($eProducer->getManageRequestAvailableAt(), \util\DateUi::DATE)]);

			$h .= ' <a data-ajax="/amap/producer:doCancelManage" post-id="'.$eProducer['id'].'" class="btn btn-sm btn-outline-primary" data-confirm="'.$confirm.'">'.s("Annuler la demande").'</a>';

		}

		if($eProducer->assertRequestManage()) {

			$confirm = s("{producer} recevra un e-mail et pourra répondre depuis l'onglet Paramétrage de l'AMAP.", ['producer' => encode($eProducer['producer']['name'])]);

			$h .= ' <a data-ajax="/amap/producer:doRequestManage" post-id="'.$eProducer['id'].'" class="btn btn-sm btn-outline-primary" data-confirm="'.$confirm.'">'.s("Demander à gérer ses contrats").'</a>';

		} else if(
			$eProducer->canRequestManage() and
			$eProducer['producer']->active() and
			in_array($eProducer['manage'], [Producer::NONE, Producer::REFUSED], TRUE) and
			$eProducer->isManageRequestDelayed()
		) {
			$h .= ' <span class="util-annotation">'.s("Nouvelle demande possible à partir du {date}", ['date' => \util\DateUi::numeric($eProducer->getManageRequestAvailableAt(), \util\DateUi::DATE)]).'</span>';
		}

		return $h;

	}

	/**
	 * Le départ de l'AMAP, en dernier sur l'écran de paramétrage, sous les réglages de tous les jours. Le
	 * bouton ouvre le panneau qui dit ce que le départ emporte (`HeaderUi::leave()`).
	 *
	 * Pas de roue au titre de l'AMAP, contrairement à celui d'une boutique (`shop\HeaderUi::getShop()`) :
	 * les réglages de la structure dans l'AMAP tiennent dans l'onglet Paramétrage, et le départ avec eux
	 * (décidé le 2026-11-21).
	 */
	public function getLeave(Producer $eProducer): string {

		if($eProducer->assertArchive() === FALSE) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Zone de danger"), class: 'mt-2');

		$row = '<div class="util-deck-row">';
			$row .= '<div class="util-deck-row-name">';
				$row .= s("Quitter cette AMAP");
				$row .= \util\FormUi::info(s("Pour revenir, il faudra que l'AMAP vous réactive ou vous invite de nouveau."));
			$row .= '</div>';
			$row .= '<div class="util-deck-aside"><a href="'.HeaderUi::urlLeave($eProducer).'" class="btn btn-danger-light">'.s("Quitter").'</a></div>';
		$row .= '</div>';

		$h .= '<div class="util-cards util-cards-1">';
			$h .= \main\DesignUi::getDeckFold($row);
		$h .= '</div>';

		return $h;

	}

	public static function urlUpdate(Producer $eProducer): string {
		return '/amap/producer:update?id='.$eProducer['id'];
	}

	/**
	 * Le lien du site du producteur, nommé par son hôte, dans les informations de la fiche.
	 */
	protected function getWebsite(\structure\Structure $eStructureProducer): string {

		// Le type `url` du cadriciel exige le schéma (`framework/core/Filter.php:617`) : l'hôte est donc toujours là.
		$host = parse_url($eStructureProducer['url'], PHP_URL_HOST);

		return '<a href="'.encode($eStructureProducer['url']).'" target="_blank" class="btn btn-outline-primary">'.encode($host).'</a>';

	}

	public function update(Producer $eProducer): \Panel {

		$eStructureAmap = $eProducer['amap'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/producer:doUpdateDescription');

			$h .= $form->hidden('id', $eProducer['id']);

			$h .= $form->group(
				self::p('photo')->label,
				new ProducerPhotoUi()->getCamera($eProducer)
			);

			$h .= $form->dynamicGroup($eProducer, 'description');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"), ['class' => 'btn btn-secondary'])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-producer-update',
			title: s("Présenter {value}", encode($eProducer['producer']['name'])),
			subTitle: \structure\StructureUi::getPanelHeader($eStructureAmap),
			body: $h
		);

	}

	/**
	 * Le retrait d'un producteur par le bureau, sur le motif du retrait d'un adhérent
	 * (`CustomerUi::retire()`) : ce que le retrait change et ce qu'il laisse, puis, pour chaque
	 * souscription signée qui court chez lui, son choix entre la garder et en demander l'annulation au
	 * producteur. Ce que le panneau montre a été posé par
	 * `ProducerLib::prepareArchive()`. Même panneau que le départ vu du producteur
	 * (`HeaderUi::leave()`), puisque c'est le même fait.
	 *
	 * La réactivation défait le retrait, d'où `reversible`. La note de tête ne dit que cela : elle
	 * vaut pour le geste entier, et ce qu'une annulation devient se lit sous le choix « Annuler » de
	 * la souscription qu'elle touche (`SubscriptionRequestUi::getCancelOutcome()`).
	 */
	public function archive(Producer $eProducer, \structure\Member $eMember = new \structure\Member(), int $referents = 0, int $holds = 0, ?string $holdsFrom = NULL): \Panel {

		$eProducer->expects(['cSubscriptionRunning', 'deliveringUntil']);

		$name = encode($eProducer['producer']['name']);
		$cSubscriptionRunning = $eProducer['cSubscriptionRunning'];

		// La liste du bureau garde le producteur jusqu'au jour de son dernier panier compris (`ProducerLib::getDeliveringSql()`), d'où « après le ».
		// Une souscription résiliée qui doit encore un panier n'est pas listée ici : sans souscription en cours, la ligne ne date rien.
		$goes = [
			($cSubscriptionRunning->empty() or $eProducer['deliveringUntil'] === NULL)
				? s("<b>{name}</b> passera parmi les anciens producteurs de l'AMAP.", ['name' => $name])
				: p("<b>{name}</b> passera parmi les anciens producteurs après le {date}, à la fin de sa souscription en cours.", "<b>{name}</b> passera parmi les anciens producteurs après le {date}, à la fin de ses souscriptions en cours.", $cSubscriptionRunning->count(), ['name' => $name, 'date' => \util\DateUi::numeric($eProducer['deliveringUntil'])]),
			s("Les adhérents ne pourront plus souscrire à ses contrats.")
		];

		// Même ligne que le départ vu du producteur (`HeaderUi::leave()`), datée par la première date perdue.
		if($holds > 0) {
			$goes[] = p("Il ne livrera pas la distribution du {date}, où aucune souscription ne l'attend.", "Il ne livrera pas les {value} distributions où aucune souscription ne l'attend, à partir du {date}.", $holds, ['date' => \util\DateUi::numeric($holdsFrom)]);
		}

		if($referents > 0) {
			$goes[] = p("{value} référent n'aura plus de producteur à suivre.", "{value} référents n'auront plus de producteur à suivre.", $referents);
		}

		$stays = [];

		if($cSubscriptionRunning->notEmpty()) {
			$stays[] = s("Le producteur livre une souscription gardée jusqu'à sa fin ou jusqu'à ce que le bureau la résilie, et elle reste visible chez l'adhérent comme sur la feuille de distribution.");
		}

		$stays[] = s("Sa présentation et ses contrats restent attachés à ce producteur.");
		$stays[] = s("Sa structure garde ses données.");

		if($eMember->notEmpty()) {

			$user = encode($eMember['user']->getName());

			if($eMember['leaving']) {
				$goes[] = s("{user} ne sera plus membre de l'AMAP.", ['user' => $user]);
			} else {
				$stays[] = s("{user} reste membre de l'AMAP.", ['user' => $user]);
			}

		}

		$note = s("Vous pourrez le réactiver par la suite.");

		// Sans souscription en cours, aucun champ ne porte de libellé : sur deux colonnes, le bouton
		// tomberait au tiers de la largeur, sous un bloc qui la prend toute.
		$form = new \util\FormUi(['columns' => $cSubscriptionRunning->empty() ? 1 : 2]);

		$h = $form->openAjax('/amap/producer:doArchive');

			$h .= $form->hidden('id', $eProducer);
			$h .= $form->hidden('origin', 'producer');

			if($cSubscriptionRunning->notEmpty()) {

				$h .= '<h3 class="mt-2">'.p("{value} souscription en cours", "{value} souscriptions en cours", $cSubscriptionRunning->count()).'</h3>';

				foreach($cSubscriptionRunning as $eSubscription) {
					$h .= $this->getArchiveSubscription($form, $eSubscription);
				}

			}

			$h .= $form->group(
				content: $form->submit(s("Sortir ce producteur de l'AMAP"), ['class' => 'btn btn-danger', 'data-confirm' => s("Sortir ce producteur de l'AMAP ?")])
			);

		$h .= $form->close();

		return \main\DesignUi::getDeletePanel(
			'panel-producer-archive',
			s("Sortir ce producteur de l'AMAP"),
			$name,
			$goes,
			$stays,
			$note,
			'',
			fields: $h,
			reversible: TRUE
		);

	}

	/**
	 * Ce qui retient l'AMAP, producteur par producteur (`cProducerServing`, posé par
	 * `CloseLib::fillProducersServing()`), dans le panneau qui refuse sa fermeture
	 * (`\structure\StructureAmapUi::breakClose()`) : un formulaire sans action, pour la mise en colonnes des
	 * lignes, comme le retrait d'un producteur (`ProducerUi::archive()`).
	 */
	public function getCloseServing(\structure\Structure $eStructure): string {

		$form = new \util\FormUi(['columns' => 2]);

		$h = $form->open('structure-close-serving');

			foreach($eStructure['cProducerServing'] as $eProducer) {
				$h .= $this->getServing($form, $eProducer);
			}

		$h .= $form->close();

		return $h;

	}

	/**
	 * Ce qui retient l'AMAP chez ce producteur, dans le panneau qui refuse sa fermeture : ses contrats qui
	 * ont encore des paniers à livrer, ou, retiré, chacune de ses souscriptions qui en ont, que le bureau
	 * peut résilier, puis ce que chaque adhérent doit encore. Quand un règlement y attend
	 * (`unpaid`), le bloc finit par l'onglet du producteur où il se note, même quand aucune ligne ne le
	 * nomme : une cause sans phrase, comme un contrat qui court sur facture, garde ainsi son renvoi.
	 */
	public function getServing(\util\FormUi $form, Producer $eProducer): string {

		$name = encode($eProducer['producer']['name']);

		$h = '<h3 class="mt-2">'.$name.'</h3>';

		foreach($eProducer['cContractServing'] as $eContract) {

			$label = encode($eContract['name']);
			$label .= '<div class="util-annotation">'.p("{value} souscription, dernière livraison le {date}", "{value} souscriptions, dernière livraison le {date}", $eContract['subscriptions'], ['date' => ContractWaitingUi::getDay($eContract['until'])]).'</div>';

			$h .= $form->group(
				label: $label,
				content: '<a href="'.ContractUi::urlContract($eContract['producer']['amap'], $eContract).'" class="btn btn-sm btn-outline-primary">'.s("Voir les adhérents").'</a>'
			);

		}

		foreach($eProducer['cSubscriptionServing'] as $eSubscription) {

			$label = encode($eSubscription['customer']->getName());
			$label .= '<div class="util-annotation">'.s("{contract}, dernière livraison le {date}", ['contract' => encode($eSubscription['contract']['name']), 'date' => ContractWaitingUi::getDay($eSubscription['until'])]).'</div>';

			// Une souscription résiliée qui livre encore ses dernières dates ne se résilie pas une seconde fois.
			$content = $eSubscription->assertCancel(Subscription::AMAP) ?
				'<a href="'.SubscriptionUi::urlCancel($eSubscription, Subscription::AMAP).'" class="btn btn-sm btn-outline-primary">'.s("Résilier cette souscription").'</a>'.
				\util\FormUi::info(s("Un e-mail prévient {value} de la résiliation.", $name)) :
				'';

			$h .= $form->group(
				label: $label,
				content: $content
			);

		}

		foreach($eProducer['unpaidByCustomer'] as ['eCustomer' => $eCustomer, 'cSubscriptionPayment' => $cSubscriptionPayment, 'wallet' => $wallet, 'owed' => $owed]) {

			$lines = [];

			foreach($cSubscriptionPayment as $eSubscriptionPayment) {
				$lines[] = '<b>'.\util\TextUi::money($eSubscriptionPayment['amount']).'</b><div class="util-annotation">'.s("Échéance du {value}", ContractWaitingUi::getDay($eSubscriptionPayment['dueAt'])).'</div>';
			}

			if($wallet > 0.0) {
				$lines[] = '<b>'.\util\TextUi::money($wallet).'</b><div class="util-annotation">'.s("À recharger sur la cagnotte pour les distributions déjà livrées").'</div>';
			}

			foreach($owed as $owedBySubscription) {
				foreach(BalanceUi::getOwedParts($owedBySubscription) as $part) {
					$lines[] = encode($part);
				}
			}

			$h .= $form->group(
				label: encode($eCustomer->getName()),
				content: implode('', array_map(fn(string $line) => '<div class="mb-1">'.$line.'</div>', $lines))
			);

		}

		if($eProducer['unpaid']) {
			$h .= $form->group(
				content: \util\FormUi::info(s("{producer} voit dans son onglet Règlements ce qui reste à régler ou à facturer.", ['producer' => $name]))
			);
		}

		return $h;

	}

	/**
	 * Une souscription du retrait : l'adhérent qui la porte et son contrat, puis ce qu'elle devient,
	 * avec le choix du retrait d'un adhérent (`SubscriptionUi::p('leave')`), qui dit déjà les paniers
	 * encore livrés et ce que l'annulation demanderait au producteur.
	 */
	protected function getArchiveSubscription(\util\FormUi $form, Subscription $eSubscription): string {

		$eContract = $eSubscription['contract'];

		// Une formule qui porte le nom de son contrat le redirait.
		$contract = match($eContract['profile']) {
			Contract::SEASON_BASKET => ($eSubscription['product']['name'] === $eContract['name'])
				? SubscriptionUi::getFormula($eSubscription)
				: s("{contract}, {formula}", ['contract' => encode($eContract['name']), 'formula' => SubscriptionUi::getFormula($eSubscription)]),
			Contract::ORDER_BY_DATE => encode($eContract['name'])
		};

		$label = encode($eSubscription['customer']->getName());
		$label .= '<div class="util-annotation">'.$contract.'</div>';

		return $form->group(
			label: $label,
			content: $form->dynamicField($eSubscription, 'leave['.$eSubscription['id'].']'),
			attributes: ['data-wrapper' => 'leave['.$eSubscription['id'].']']
		);

	}

	public function getInvites(\Collection $cInvite, \Collection $cInviteFinished): string {

		$h = '';

		if($cInvite->notEmpty()) {
			$h .= '<h3 class="mt-2">'.s("Invitations en cours").'</h3>';
			$h .= new \structure\InviteUi()->getManage($cInvite);
		}

		if($cInviteFinished->notEmpty()) {
			$h .= '<h3 class="mt-2">'.s("Invitations terminées").'</h3>';
			$h .= new \structure\InviteUi()->getManage($cInviteFinished);
		}

		return $h;

	}

	public function getWelcome(\structure\Structure $eStructureAmap, Producer $eProducer): string {

		return \structure\InviteUi::getCard(
			$eStructureAmap,
			encode($eStructureAmap['name']),
			s("Vous livrez désormais cette AMAP."),
			[s("Vous ouvrirez vos contrats depuis <b>{structure}</b>.", ['structure' => encode($eProducer['producer']['name'])])],
			'<a href="'.ListUi::urlAmap($eProducer['producer'], $eProducer).'" class="btn btn-primary btn-lg">'.s("Découvrir l'AMAP").'</a>',
			celebrate: TRUE
		);

	}

	public function getInvitation(\structure\Invite $eInvite): string {

		$eProducer = $eInvite['eProducer'];

		if(
			$eProducer['cStructureJoinable']->empty() and
			$eProducer['cStructureLinked']->empty() and
			$eProducer['hasProducer'] === FALSE
		) {
			return $this->getInvitationWelcome($eInvite);
		}

		$eStructureAmap = $eInvite['structure'];
		$cStructure = $eProducer['cStructureJoinable'];

		$title = s("Vous êtes invité à livrer cette AMAP");
		// Le rôle de l'invitation ne s'annonce qu'à qui n'est pas de l'équipe : les autres gardent le leur.
		$lines = [
			$eProducer['isMember']
				? s("L'AMAP verra ce que vous proposez et qui vous suit.")
				: s("Vous y serez <b>{role}</b>. L'AMAP verra ce que vous proposez et qui vous suit. Vous ne toucherez ni aux adhésions ni aux permanences.", ['role' => encode($eInvite['memberRole']['name'])])
		];

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/invite:doJoin');

			$h .= $form->hidden('key', $eInvite['key']);
			$h .= $form->hidden('do', TRUE);

			// Le formulaire ne quitte la carte que pour un vrai choix : une seule structure se nomme
			// dans la carte, plusieurs se choisissent dessous, et un refus n'a rien à accepter.
			if($cStructure->count() === 1) {

				$eStructure = $cStructure->first();

				if($eProducer['cStructureArchived']->offsetExists($eStructure['id'])) {
					$lines[] = s("<b>{structure}</b> livrera de nouveau cette AMAP. Vous y retrouverez ses contrats et ses référents.", ['structure' => encode($eStructure['name'])]);
				} else {
					$lines[] = s("Vous rattachez <b>{structure}</b> à cette AMAP, et vous y ouvrirez vos contrats depuis cette structure.", ['structure' => encode($eStructure['name'])]);
				}

				$type = self::getStructureTypeShown($eStructure, alone: TRUE);

				if($type !== NULL) {
					$lines[] = self::getStructureType($type);
				}

				$h .= $form->hidden('producer', $eStructure);

				$missing = $eStructure->getLegalMissing();

				$gesture = ($missing === [])
					? \structure\InviteUi::getGesture($form, $eInvite, s("Accepter l'invitation"), cancel: self::urlInvitationCancel($eInvite))
					: self::getLegalTodo($eStructure, $missing).self::getGestureClosed($form, $eInvite);

				$h .= \structure\InviteUi::getCard($eStructureAmap, encode($eStructureAmap['name']), $title, $lines, $gesture);

			} else if($cStructure->notEmpty()) {

				// Forme d'une invitation de groupe (`InviteUi::checkDefault()`) : le choix à gauche, le geste à côté,
				// qui passe dessous sur un téléphone.
				$h .= \structure\InviteUi::getCard($eStructureAmap, encode($eStructureAmap['name']), $title, $lines);

				$side = '<div class="util-block">';

					if($cStructure->find(fn(\structure\Structure $eStructure) => $eStructure->isLegalInfo())->notEmpty()) {
						$side .= \structure\InviteUi::getGestureSide($form, $eInvite, s("Accepter l'invitation"), self::urlInvitationCancel($eInvite));
					} else {
						$side .= self::getGestureClosed($form, $eInvite);
					}

				$side .= '</div>';

				$h .= \main\DesignUi::getLayoutAside($form->dynamicGroup($eProducer, 'producer*'), $side, NULL, attributes: ['class' => 'mt-2']);

			} else {

				$h .= \structure\InviteUi::getCard($eStructureAmap, encode($eStructureAmap['name']), $title, $lines);

				if($eProducer['cStructureLinked']->notEmpty()) {
					$h .= $this->getJoinLinked($eProducer);
				} else {
					$h .= $this->getJoinNotAdmin();
				}

				$h .= '<div class="mt-2">'.\structure\InviteUi::getCancel(self::urlInvitationCancel($eInvite)).'</div>';

			}

		$h .= $form->close();

		return $h;

	}

	/**
	 * Ce qui manque à la structure, et le panneau de l'identité légale qui le demande, qui recharge la page
	 * à l'enregistrement. À l'invitation, ce que `ProducerLib::create()` refuserait sinon : la page
	 * rechargée rouvre « Accepter l'invitation ». Sur la liste de ses AMAP et sur la page d'une AMAP, avec
	 * `$sales`, ses ventes d'AMAP que la tâche de nuit ne passe pas livrées, comptées sur toutes ses AMAP
	 * comme la ligne de son accueil (`DashboardLib::getLegal()`).
	 */
	public static function getLegalTodo(\structure\Structure $eStructure, array $missing, ?int $sales = NULL): string {

		$h = '<div class="util-block-todo mb-2">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Renseignez {missing} de votre structure", ['missing' => \structure\StructureUi::getLegalMissingList($missing)]).'</div>';
				if($sales !== NULL) {
					$h .= '<div class="util-block-info-help">'.p("{value} vente d'AMAP en a besoin pour être livrée et facturée.", "{value} ventes d'AMAP en ont besoin pour être livrées et facturées.", $sales).'</div>';
				}
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.self::urlLegal($eStructure).'" class="btn">'.s("Compléter mes informations").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Accepter l'invitation » fermé, sans la case des conditions d'utilisation : rien ne s'accepte
	 * encore, et la page rechargée par le panneau la remet avec le bouton ouvert.
	 */
	protected static function getGestureClosed(\util\FormUi $form, \structure\Invite $eInvite): string {
		return $form->submit(s("Accepter l'invitation"), ['class' => 'btn btn-lg btn-primary', 'disabled' => TRUE]).' '.\structure\InviteUi::getCancel(self::urlInvitationCancel($eInvite));
	}

	/**
	 * « Annuler » laisse l'invitation en attente et ramène à l'accueil : celle reçue à une adresse y attend
	 * dans les invitations en attente, celle reçue par un lien n'y figure pas, et le message le dit.
	 */
	protected static function urlInvitationCancel(\structure\Invite $eInvite): string {
		return ($eInvite['email'] === NULL) ? '/?success='.urlencode('amap\Producer::invitationPending') : '/';
	}

	protected static function urlLegal(\structure\Structure $eStructure): string {
		return '/structure/structure:updateLegal?id='.$eStructure['id'];
	}

	/**
	 * L'invitation, en tête de la page d'arrivée de la structure que la personne vient de créer pour
	 * y répondre : la structure est déjà choisie, il ne reste qu'à accepter.
	 */
	public function getStartedInvitation(\structure\Invite $eInvite, \structure\Structure $eStructure): string {

		$eStructureAmap = $eInvite['structure'];
		$missing = $eStructure->getLegalMissing();

		// Identité complète ou non, la structure de test doit se reconnaitre.
		$type = self::getStructureTypeShown($eStructure, alone: TRUE);

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/invite:doJoin', ['class' => 'util-deck util-deck-lg util-deck-accent-todo mb-2']);

			$h .= $form->hidden('key', $eInvite['key']);
			$h .= $form->hidden('do', TRUE);
			$h .= $form->hidden('producer', $eStructure);

			$h .= \main\DesignUi::getDeckHead(
				'basket',
				'amap',
				s("Livrer {value}", encode($eStructureAmap['name'])),
				[
					($missing === [])
						? s("L'AMAP vous a invité à la livrer. Vous rattachez {structure} à cette AMAP, puis vous choisissez vos dates.", ['structure' => encode($eStructure['name'])])
						: s("Renseignez {missing} de votre structure pour accepter l'invitation de l'AMAP.", ['missing' => \structure\StructureUi::getLegalMissingList($missing)]),
					($type === NULL) ? '' : self::getStructureType($type)
				],
				more: ($missing === [] and $eInvite['tosRequired']) ? '<div data-wrapper="tos">'.\structure\InviteUi::getTos($form).'</div>' : ''
			);

			$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-1">';
				if($missing === []) {
					$h .= $form->submit(\Asset::icon('check-lg').' '.s("Accepter l'invitation"), ['class' => 'btn btn-sm btn-amap-light', 'data-waiter' => s("En cours...")]);
				} else {
					$h .= '<a href="'.self::urlLegal($eStructure).'" class="btn btn-sm btn-amap-light">'.s("Compléter mes informations").'</a>';
				}
			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * La ligne de la mise en route qui dit où coller le lien d'une AMAP, pour une structure que la page
	 * a jugée sans AMAP et sans invitation qui l'attend (`amapJoin`, `structure:start`).
	 */
	public function getStartedJoin(\structure\Structure $eStructure): string {

		if($eStructure['amapJoin'] === FALSE) {
			return '';
		}

		return '<p class="util-annotation mt-2">'.s("Une AMAP vous a envoyé un lien d'invitation ? Collez-le dans <link>Rejoindre une AMAP</link>.", ['link' => '<a href="'.ListUi::urlJoin($eStructure).'">']).'</p>';

	}

	protected function getInvitationWelcome(\structure\Invite $eInvite): string {

		$eUser = $eInvite['eProducer']['user'];
		$amap = encode($eInvite['eProducer']['amap']['name']);

		$text = s("{amap} vous invite à la livrer. Créez d'abord votre structure : c'est depuis elle que vous ouvrirez vos contrats.", ['amap' => $amap]);

		// L'accueil retrouve une invitation par l'adresse du compte : une invitation par lien
		// n'en porte pas, et ne revient que par sa clé, au bout de « Créer ma structure ».
		if($eInvite['email'] !== NULL) {
			$text .= ' '.s("Vous retrouverez cette invitation sur votre accueil.");
		}

		if($eInvite['expiresAt'] !== NULL) {
			$text .= ' '.s("Elle reste valable jusqu'au {value}.", \util\DateUi::textual($eInvite['expiresAt'], \util\DateUi::DATE));
		}

		return \main\DesignUi::getWelcome(
			($eUser['firstName'] !== NULL) ? s("Bienvenue, {value}.", encode($eUser['firstName'])) : s("Bienvenue."),
			'<p>'.$text.'</p>',
			\Asset::svg('main', 'friends/escargot.svg'),
			'<a href="/demarrer/ferme?inviteKey='.urlencode($eInvite['key']).'" class="btn btn-primary btn-lg">'.s("Créer ma structure").'</a>'
		);

	}

	protected function getJoinLinked(Producer $eProducer): string {

		$cStructure = $eProducer['cStructureLinked'];

		$title = ($cStructure->count() === 1) ?
			s("{structure} livre déjà {amap}.", ['structure' => encode($cStructure->first()['name']), 'amap' => encode($eProducer['amap']['name'])]) :
			s("Vos structures livrent déjà {amap}.", ['amap' => encode($eProducer['amap']['name'])]);

		return $this->getJoinRefused($title);

	}

	protected function getJoinNotAdmin(): string {

		return $this->getJoinRefused(
			s("Seul un administrateur peut rattacher une structure à une AMAP, et vous n'en administrez aucune."),
			s("Demandez à un administrateur de la vôtre de vous nommer administrateur, ou à l'AMAP d'inviter l'un d'eux.")
		);

	}

	protected function getJoinRefused(string $title, ?string $help = NULL): string {

		$h = '<div class="util-block-info">';
			$h .= \Asset::icon('info-circle', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.$title.'</div>';
				if($help !== NULL) {
					$h .= '<div class="util-block-info-help">'.$help.'</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * `$cStructureArchived` porte les structures qui ont livré cette AMAP et en ont été retirées :
	 * choisies, elles y reprennent leur place, et la liste le dit sous leur nom. Une structure à qui
	 * manquent ses informations légales ne se coche pas, `ProducerLib::create()` la refusant, et sa raison
	 * mène au panneau qui les demande.
	 */
	public static function getStructureValues(\Collection $cStructure, \Collection $cStructureArchived): array {

		$values = [];

		foreach($cStructure as $eStructure) {

			$missing = $eStructure->getLegalMissing();

			$label = '<b>'.encode($eStructure['name']).'</b>';
			$label .= '<br/><span class="util-annotation">'.self::getStructureType(self::getStructureTypeShown($eStructure, alone: FALSE)).'</span>';

			if($eStructure['legalCity'] !== NULL) {
				$label .= '<br/><span class="util-annotation">'.encode($eStructure['legalCity']).'</span>';
			}

			if($cStructureArchived->offsetExists($eStructure['id'])) {
				$label .= '<br/><span class="util-annotation">'.s("Livrera de nouveau cette AMAP").'</span>';
			}

			if($missing !== []) {
				$label = \util\FormUi::radioOption($label, s("Renseignez d'abord {missing}", ['missing' => \structure\StructureUi::getLegalMissingList($missing)]).' <a href="'.self::urlLegal($eStructure).'">'.s("Compléter mes informations").'</a>');
			}

			$values[$eStructure['id']] = [
				'value' => $eStructure['id'],
				'label' => $label,
				'attributes' => ($missing === []) ? [] : ['disabled' => 'disabled']
			];

		}

		return $values;

	}

	/**
	 * Le type que dit la ligne sous une structure à l'acceptation, pour qu'une structure de test se
	 * reconnaisse avant de livrer de vrais adhérents (décidé le 2026-11-25). Proposée avec d'autres,
	 * chacune dit le sien ; seule, elle ne le dit que s'il est de test (NULL : pas de ligne).
	 * L'identité légale n'y entre pas : la ligne est due même quand elle bloque l'acceptation.
	 */
	public static function getStructureTypeShown(\structure\Structure $eStructure, bool $alone): ?string {

		if($alone and $eStructure['producerType'] !== \structure\Structure::TEST) {
			return NULL;
		}

		return $eStructure['producerType'];

	}

	protected static function getStructureType(string $type): string {

		$producerType = \structure\StructureUi::p('producerType');

		$label = ($type === \structure\Structure::TEST)
			? s("Structure de test, ses ventes n'ont aucune valeur légale")
			: $producerType->displayValues[$type];

		if($producerType->displayIcons[$type] === NULL) {
			return $label;
		}

		return $producerType->displayIcons[$type].' '.$label;

	}

	/**
	 * La seule structure qui peut entrer, quand les autres ne le peuvent pas encore, est déjà cochée.
	 */
	public static function getStructureSelected(\Collection $cStructure): ?int {

		$cStructureLegal = $cStructure->find(fn(\structure\Structure $eStructure) => $eStructure->isLegalInfo());

		return ($cStructureLegal->count() === 1 and $cStructure->count() > 1) ? $cStructureLegal->first()['id'] : NULL;

	}

	/**
	 * L'onglet Découvrir de Mon espace : les lieux de distribution, puis les producteurs de l'AMAP, chacun avec
	 * sa ville, les contrats que l'adhérent y tient et les noms de ses référents. L'adhérent écrit au bureau, à
	 * l'adresse de l'AMAP, et jamais à un référent, dont l'adresse est celle de son compte.
	 */
	public function getSpace(\structure\Structure $eStructure, \Collection $cPoint, \Collection $cProducer): string {

		$h = '';

		// Les lieux se détachent des producteurs qui les suivent comme les cartes d'une section se
		// détachent du titre suivant.
		if($cPoint->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h2', p("Lieu de distribution", "Lieux de distribution", $cPoint->count()));

			$h .= '<div class="mb-2">';

				foreach($cPoint as $ePoint) {

					$h .= '<div class="util-block">';
						$h .= '<b>'.encode($ePoint['name']).'</b>';
						if($ePoint['place'] !== NULL and $ePoint->hasPlaceInAddress() === FALSE) {
							$h .= ' · '.encode($ePoint['place']);
						}
						if($ePoint['address'] !== NULL) {
							$h .= '<div>'.encode($ePoint['address']).'</div>';
						}
						if($ePoint['description'] !== NULL) {
							$h .= '<div class="color-muted">'.encode($ePoint['description']).'</div>';
						}
					$h .= '</div>';

				}

			$h .= '</div>';

		}

		if($cProducer->empty()) {
			return $h;
		}

		\Asset::css('amap', 'referent.css');

		$h .= \main\DesignUi::getTitle('h2', s("Les producteurs de l'AMAP"), '<a href="mailto:'.encode($eStructure['legalEmail']).'" class="btn btn-outline-primary">'.\Asset::icon('envelope').' '.s("Écrire au bureau").'</a>', $cPoint->notEmpty() ? 'mt-2' : '');

		$h .= '<div class="util-cards util-cards-3">';

			foreach($cProducer as $eProducer) {

				$eStructureProducer = $eProducer['producer'];

				$h .= '<div class="util-card">';
					$h .= '<div class="util-card-title">'.encode($eStructureProducer['name']).'</div>';
					if($eStructureProducer['legalCity'] !== NULL) {
						$h .= '<div class="util-card-info">'.encode($eStructureProducer['legalCity']).'</div>';
					}
					// Un adhérent peut tenir deux souscriptions du même contrat : le contrat se nomme une fois, comme sur la tuile.
					$contracts = array_unique($eProducer['cSubscriptionRunning']->makeArray(fn(Subscription $eSubscription) => encode($eSubscription['contract']['name'])));
					if($contracts !== []) {
						$h .= '<div class="util-annotation">'.p("Contrat {names}", "Contrats {names}", count($contracts), ['names' => implode(', ', $contracts)]).'</div>';
					}
					if($eProducer['cReferent']->notEmpty()) {
						$h .= '<div class="util-annotation mt-1">'.s("Suivi par").'</div>';
						foreach($eProducer['cReferent'] as $eReferent) {
							$h .= '<div><span class="amap-referent-record">'.\user\UserUi::getPerson($eReferent['user'], '1.5rem').'</span></div>';
						}
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Producer::model()->describer($property, [
			'producer' => s("Au nom de"),
			'photo' => s("Photo de ce producteur sur le site internet"),
			'description' => s("Présentation de ce producteur pour les adhérents et pour les visiteurs du site internet"),
			'manage' => s("Laisser l'AMAP gérer vos contrats en votre nom"),
			'contentAnnouncedDays' => s("Contenu des livraisons annoncé aux adhérents"),
			'emailSubscription' => s("Recevoir un e-mail à chaque nouvelle souscription à vos contrats")
		]);

		switch($property) {

			case 'producer' :

				$d->field = fn(\util\FormUi $form, Producer $e) => $form->radios(
					'producer',
					// ProducerUi:: et non self:: : le rendu lie le callback à PropertyDescriber
					// (Form.u.php:522), où self ne désigne plus cette classe.
					ProducerUi::getStructureValues($e['cStructureJoinable'], $e['cStructureArchived']),
					ProducerUi::getStructureSelected($e['cStructureJoinable']),
					['required' => TRUE]
				);

				break;

			// Un interrupteur par membre sur l'onglet Paramétrage (`getAbsenceRow()`), et aucun champ : le
			// libellé de chacun est sa valeur.
			case 'absenceBy' :
				$d->values = [
					Producer::CUSTOMER => s("Laisser l'adhérent poser son absence"),
					Producer::REFERENT => s("Laisser votre référent poser une absence avant le délai de prévenance")
				];
				break;

			case 'contentAnnouncedDays' :
				$d->append = s("jours avant la distribution");
				break;

			case 'emailSubscription' :
				$d->field = 'yesNo';
				break;

			// Les valeurs du schéma sont celles de `\series\Repeat`, et leurs libellés ceux du rythme de
			// « Plusieurs dates » d'une boutique : le même choix se dit avec les mêmes mots.
			case 'datesFrequency' :
				$d->field = 'select';
				$d->values = \series\RepeatUi::p('frequency')->values;
				$d->placeholder = s("Aucun rythme");
				break;

		}

		return $d;

	}

}
?>
