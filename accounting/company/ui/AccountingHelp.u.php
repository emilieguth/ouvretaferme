<?php
namespace company;

class AccountingHelpUi {

	public function __construct() {

		\Asset::css('company', 'company.css');

	}

	public static function p(string $property): \PropertyDescriber {

		$d = AccountingHelp::model()->describer($property, [
			'status' => s("État"),
			'createdAt' => s("Demande déposée le"),
			'processingAt' => s("Demande prise en charge le"),
			'doneAt' => s("Demande traitée le"),
			'updatedAt' => s("Dernière mise à jour"),
			'user' => s("Demandé par"),
			'software' => s("Logiciel de votre cabinet"),
		]);

		switch($property) {

			case 'status' :
				$d->values = [
					AccountingHelp::WAITING => s("En attente de traitement"),
					AccountingHelp::PROCESSING => s("En cours de traitement"),
					AccountingHelp::INCOMPLETE => s("Attente d'un retour"),
					AccountingHelp::DONE => s("Traitée"),
				];
				break;

			case 'software' :
				$d->values = [
					AccountingHelp::ISTEA => s("ISTEA"),
					AccountingHelp::ISAGRI => s("Isagri"),
					AccountingHelp::QUADRA => s("Quadra"),
					AccountingHelp::CEGID => s("Cegid"),
					AccountingHelp::OTHER => s("Autre"),
				];
				$d->field = 'select';
				$d->attributes['placeholder'] = '';
				break;

			case 'softwareOther' :
				$d->attributes['placeholder'] = s("Nom du logiciel");
				break;

		}

		return $d;

	}

	public static function getFileLabel(string $type): string {

		return match($type) {
			\help\File::ASSET => s("Tableau des immobilisations"),
			\help\File::GRANT => s("Tableau des subventions"),
			\help\File::FEC => s("Fichier des écritures comptables (FEC)"),
			\help\File::FINANCIAL_STATEMENTS => s("Bilan et compte de résultat"),
			\help\File::ACCOUNTING => s("Dossier comptable complet"),
			\help\File::OTHER => s("Pièce jointe"),
		};

	}

	private static function getFilesLabel(string $type): string {

		return match($type) {
			\help\File::ASSET => s("Tableaux des immobilisations"),
			\help\File::GRANT => s("Tableaux des subventions"),
			\help\File::ACCOUNTING => s("Dossiers comptables complets"),
		};

	}

	/**
	 * L'encart posé sur les écrans d'import, qui n'ont pas de rapport entre eux mais posent la même
	 * question à qui débute. Il mène au formulaire, ou à l'état de la demande si elle existe déjà.
	 */
	public function getBanner(\structure\Structure $eStructure, AccountingHelp $eAccountingHelp = new AccountingHelp()): string {

		if($eStructure->acceptRealService() === FALSE) {
			return \structure\StructureUi::getRealServiceInfo(self::getRealServiceRefusal());
		}

		$url = \structure\StructureUi::urlBase($eStructure).'/company/accountingHelp';

		if($eAccountingHelp->notEmpty()) {

			[$title, $text] = self::getPendingSummary($eAccountingHelp);

			return \main\DesignUi::getStartPoster(
				title: $title,
				content: '<p>'.$text.'</p>',
				buttons: '<a href="'.$url.'" class="btn btn-primary">'.s("Voir ma demande").'</a>'
			);

		}

		return \main\DesignUi::getStartPoster(
			title: s("Vous avez besoin d'aide pour initialiser votre comptabilité ?"),
			content: '<p>'.s("Déposez les documents remis par votre comptable, nous nous chargeons de la reprise.").'</p>',
			buttons: '<a href="'.$url.'" class="btn btn-primary">'.s("Déposer mes documents").'</a>'
		);

	}

	public static function getRealServiceRefusal(): string {
		return s("Une structure de formation ne confie pas sa comptabilité à l'équipe de {siteName}.");
	}

	/**
	 * Une demande traitée n'arrive jamais ici : getPendingByStructure() l'écarte.
	 *
	 * @return array{0: string, 1: string} titre et phrase
	 */
	public static function getPendingSummary(AccountingHelp $eAccountingHelp): array {

		return match($eAccountingHelp['status']) {
			AccountingHelp::WAITING, AccountingHelp::PROCESSING => [
				s("Votre demande d'aide est en cours"),
				s("Elle est <b>{status}</b>. Nous revenons vers vous dès qu'elle avance.", [
					'status' => mb_strtolower(self::p('status')->values[$eAccountingHelp['status']]),
				]),
			],
			AccountingHelp::INCOMPLETE => [
				s("Votre demande d'aide attend votre réponse"),
				self::getIncompleteText(),
			],
		};

	}

	private static function getIncompleteText(): string {
		return s("Il nous manque des documents ou des informations pour reprendre votre comptabilité. Nous vous avons écrit, votre réponse nous permettra de continuer.");
	}

	public function getHeader(AccountingHelp $eAccountingHelp): string {

		$state = self::getStatusBadge($eAccountingHelp['status']);

		$context = s("Demande déposée le {date} par {user}", [
			'date' => \util\DateUi::numeric($eAccountingHelp['createdAt'], \util\DateUi::DATE_HOUR_MINUTE),
			'user' => \user\UserUi::name($eAccountingHelp['user']),
		]).self::getSoftwareContext($eAccountingHelp);

		return \main\DesignUi::getPageHeader(s("Aide à l'initialisation de votre comptabilité"), context: $context, state: $state, back: NULL);

	}

	private static function getSoftwareContext(AccountingHelp $eAccountingHelp): string {

		if($eAccountingHelp['software'] === NULL) {
			return '';
		}

		return ', '.s("cabinet sur {software}", [
			'software' => match($eAccountingHelp['software']) {
				AccountingHelp::ISTEA, AccountingHelp::ISAGRI, AccountingHelp::QUADRA, AccountingHelp::CEGID => self::p('software')->values[$eAccountingHelp['software']],
				AccountingHelp::OTHER => encode($eAccountingHelp['softwareOther']),
			},
		]);

	}

	private static function getStatusBadge(string $status): string {
		return '<span class="btn btn-badge btn-sm badge badge-'.self::getStatusTint($status).' btn-readonly badge-dot">'.self::p('status')->values[$status].'</span>';
	}

	private static function getStatusTint(string $status): string {

		return match($status) {
			AccountingHelp::WAITING => 'neutral',
			AccountingHelp::PROCESSING => 'info',
			AccountingHelp::INCOMPLETE => 'accounting',
			AccountingHelp::DONE => 'success',
		};

	}

	public function show(\structure\Structure $eStructure, AccountingHelp $eAccountingHelp, \Collection $cMessage, bool $reply): string {

		$text = match($eAccountingHelp['status']) {
			AccountingHelp::WAITING => s("Votre demande nous est bien parvenue. Nous la prendrons en charge et reviendrons vers vous ici et par e-mail."),
			AccountingHelp::PROCESSING => s("Nous travaillons sur votre demande. Nous reviendrons vers vous ici et par e-mail."),
			AccountingHelp::INCOMPLETE => NULL,
			AccountingHelp::DONE => s("Votre demande a été traitée le {date}. Votre comptabilité est reprise dans Ouvretaferme.", ['date' => \util\DateUi::numeric($eAccountingHelp['doneAt'], \util\DateUi::DATE)]),
		};

		$h = '<div id="accounting-help-request">';

			if($text !== NULL) {
				$h .= '<div class="util-block-info">'.$text.'</div>';
			}

			$h .= \main\DesignUi::getTitle('h3', s("Échanges").($cMessage->empty() ? '' : ' '.\main\DesignUi::getCounter($cMessage->count())), '<div>'.$this->getThreadButton($eStructure, $eAccountingHelp).'</div>', 'mt-2');

			$url = fn(\help\File $eFile): string => \structure\StructureUi::urlConnected('/company/accountingHelp:download', $eStructure).'&accountingHelp='.$eFile['accountingHelp']['id'].'&id='.$eFile['id'];

			if($cMessage->notEmpty()) {
				$h .= $this->getThread($cMessage, $url, \help\Message::STRUCTURE);
			}

			if($eAccountingHelp['status'] !== AccountingHelp::DONE) {
				$h .= $this->getReply($this->getStructureMessageForm($eStructure), $reply);
			}

			$h .= $this->getRequest($eAccountingHelp, $url);

		$h .= '</div>';

		return $h;

	}

	private function getThreadButton(\structure\Structure $eStructure, AccountingHelp $eAccountingHelp): string {

		if($eAccountingHelp['status'] === AccountingHelp::DONE) {
			return '<a href="'.\structure\StructureUi::urlBase($eStructure).'/company/accountingHelp?new=1" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Faire une nouvelle demande").'</a>';
		}

		return '<a onclick="CompanyAccountingHelpReply.toggle()" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.self::getMessageTitle($eAccountingHelp).'</a>';

	}

	private static function getMessageTitle(AccountingHelp $eAccountingHelp): string {

		return match($eAccountingHelp['status']) {
			AccountingHelp::INCOMPLETE => s("Répondre"),
			AccountingHelp::WAITING, AccountingHelp::PROCESSING, AccountingHelp::DONE => s("Écrire à l'équipe"),
		};

	}

	private function getThread(\Collection $cMessage, \Closure $url, string $side): string {

		$rows = '';

		foreach($cMessage as $eMessage) {

			$eUserAuthor = $eMessage['sentBy']->empty() ? $eMessage['user'] : $eMessage['sentBy'];

			$rows .= '<div class="util-deck-row util-deck-row-top'.($eMessage['unread'] ? ' util-deck-row-unread' : '').'">';

				$rows .= \user\UserUi::getVignette($eUserAuthor, '1.75rem');

				$rows .= '<div class="util-deck-row-name">';

					if($side === \help\Message::TEAM) {
						$rows .= '<b><a href="/user/admin/?id='.$eUserAuthor['id'].'">'.\user\UserUi::name($eUserAuthor).'</a></b>';
					} else {
						$rows .= '<b>'.\user\UserUi::name($eUserAuthor).'</b>';
					}

					if($eMessage['side'] === \help\Message::TEAM) {
						$rows .= ' <span class="badge badge-outline">'.s("Équipe Ouvretaferme").'</span>';
					}

					if($eMessage->isDraft()) {
						$rows .= ' <span class="badge badge-draft">'.s("Pas encore envoyé").'</span>';
					}

					$rows .= '<p>'.\help\MessageUi::getContent($eMessage).'</p>';

					if($side === \help\Message::TEAM) {
						$rows .= $this->getMessageSignature($eMessage, $eUserAuthor);
					}

					if($eMessage['cFile']->notEmpty()) {

						$rows .= '<div class="util-annotation">';

							foreach($eMessage['cFile'] as $eFile) {
								$rows .= $this->getFileLink($url, $eFile, 'paperclip').' ';
							}

						$rows .= '</div>';

					}

				$rows .= '</div>';

				$rows .= '<div class="util-thread-side">';

					$date = $eMessage->isDraft() ? $eMessage['createdAt'] : $eMessage['sentAt'];

					$rows .= '<span class="util-annotation">'.\util\DateUi::numeric($date, \util\DateUi::DAY_MONTH).'</span>';

					if($side === \help\Message::TEAM and $eMessage->acceptUpdate()) {
						$rows .= $this->getMessageMenu($eMessage);
					}

				$rows .= '</div>';

			$rows .= '</div>';

		}

		$h = '<div class="util-cards util-cards-1 util-thread">';
			$h .= \main\DesignUi::getDeckFold($rows);
		$h .= '</div>';

		return $h;

	}

	private function getMessageSignature(\help\Message $eMessage, \user\User $eUserAuthor): string {

		$writer = ($eMessage['user']->is($eUserAuthor) === FALSE);
		$editor = ($eMessage['updatedBy']->notEmpty() and $eMessage['updatedBy']->is($eUserAuthor) === FALSE);

		if($writer and $editor) {
			$text = s("Écrit par {writer}, modifié par {editor}", ['writer' => \user\UserUi::name($eMessage['user']), 'editor' => \user\UserUi::name($eMessage['updatedBy'])]);
		} else if($writer) {
			$text = s("Écrit par {writer}", ['writer' => \user\UserUi::name($eMessage['user'])]);
		} else if($editor) {
			$text = s("Modifié par {editor}", ['editor' => \user\UserUi::name($eMessage['updatedBy'])]);
		} else {
			return '';
		}

		return '<div class="util-annotation">'.$text.'</div>';

	}

	private function getMessageMenu(\help\Message $eMessage): string {

		$items = '<a href="/data/admin/accountingHelp:updateMessage?accountingHelp='.$eMessage['accountingHelp']['id'].'&id='.$eMessage['id'].'" class="dropdown-item">'.s("Modifier").'</a>';
		$items .= '<a data-ajax="/data/admin/accountingHelp:doDeleteMessage" post-accounting-help="'.$eMessage['accountingHelp']['id'].'" post-id="'.$eMessage['id'].'" data-confirm="'.s("Supprimer ce message ?").'" class="dropdown-item">'.s("Supprimer").'</a>';

		return \main\DesignUi::getGear($items);

	}

	/**
	 * « Réel simplifié, plan comptable, trésorerie » : le type ne se dit qu'au plan comptable, le livre
	 * des recettes étant toujours tenu en trésorerie, et manque sur un exercice déclaré avant qu'il soit
	 * demandé.
	 */
	private function getYearRegime(\help\Year $eYear): string {

		$values = [
			\help\YearUi::p('taxSystem')->values[$eYear['taxSystem']],
			mb_strtolower(\help\YearUi::p('accountingMode')->values[$eYear['accountingMode']]),
		];

		if($eYear['accountingMode'] === \help\Year::ACCOUNTING and $eYear['accountingType'] !== NULL) {
			$values[] = mb_strtolower(\help\YearUi::p('accountingType')->values[$eYear['accountingType']]);
		}

		return implode(', ', $values);

	}

	private function getFileLink(\Closure $url, \help\File $eFile, string $icon): string {

		return '<a href="'.$url($eFile).'" data-ajax-navigation="never">'.\Asset::icon($icon).' '.encode($eFile['name']).'</a>';

	}

	/**
	 * La demande telle qu'envoyée. Les demandes d'avant les exercices déclarés n'ont que des pièces,
	 * et leurs FEC se lisent alors avec les autres documents.
	 */
	private function getRequest(AccountingHelp $eAccountingHelp, \Closure $url): string {

		$h = '';

		if($eAccountingHelp['cYear']->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h3', s("Exercices à reprendre"), class: 'mt-2');

			$h .= '<div class="util-table accounting-help-years '.($eAccountingHelp['hasAssociates'] ? 'accounting-help-years-associates' : '').'">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Exercice").'</div>';
					$h .= '<div class="hide-xs-down">'.s("Fin").'</div>';
					$h .= '<div>'.s("Régime et tenue").'</div>';
					if($eAccountingHelp['hasAssociates']) {
						$h .= '<div class="text-end hide-xs-down">'.\help\YearUi::p('associates')->label.'</div>';
					}
					$h .= '<div>'.s("Fichiers").'</div>';
				$h .= '</div>';

				foreach($eAccountingHelp['cYear'] as $eYear) {

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.mb_substr($eYear['endDate'], 0, 4).'</div>';
						$h .= '<div class="hide-xs-down">'.\util\DateUi::numeric($eYear['endDate']).'</div>';
						$h .= '<div>'.$this->getYearRegime($eYear).'</div>';
						if($eAccountingHelp['hasAssociates']) {
							$h .= '<div class="text-end hide-xs-down">'.$eYear['associates'].'</div>';
						}
						$h .= '<div>'.$this->getYearFiles($eYear, $url).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		}

		$cFileOther = $eAccountingHelp['cFile']->find(fn($e) => $e['year']->empty());

		if($cFileOther->empty()) {
			return $h;
		}

		$h .= \main\DesignUi::getTitle('h3', s("Autres documents"), class: 'mt-2');

		$h .= '<div class="util-table accounting-help-documents">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Document").'</div>';
				$h .= '<div>'.s("Fichier").'</div>';
				$h .= '<div class="hide-xs-down">'.s("Déposé le").'</div>';
			$h .= '</div>';

			foreach($cFileOther as $eFile) {

				$h .= '<div class="util-table-row">';
					$h .= '<div>'.self::getFileLabel($eFile['type']).'</div>';
					$h .= '<div>'.$this->getFileLink($url, $eFile, 'download').'</div>';
					$h .= '<div class="hide-xs-down">'.\util\DateUi::numeric($eFile['createdAt'], \util\DateUi::DATE).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	private function getYearFiles(\help\Year $eYear, \Closure $url): string {

		$h = '';

		if($eYear['fecArchive']->notEmpty()) {
			$eFileArchive = $eYear['fecArchive']['cFile']->find(fn(\help\File $eFile) => $eFile['type'] === \help\File::FEC, limit: 1);
			$h .= '<div>'.s("Dans {value}", encode($eFileArchive['name'])).'</div>';
		}

		foreach([\help\File::FEC, \help\File::FINANCIAL_STATEMENTS] as $type) {
			foreach($eYear['cFile']->find(fn(\help\File $eFile) => $eFile['type'] === $type) as $eFile) {
				$h .= '<div>'.$this->getFileLink($url, $eFile, 'download').'</div>';
			}
		}

		return $h;

	}

	/**
	 * Le formulaire ouvert par « Répondre », « Écrire à l'équipe » ou « Écrire à la structure », sous
	 * le dernier message du fil, qui se lit du plus ancien au plus récent.
	 */
	private function getReply(string $form, bool $reply): string {

		\Asset::js('company', 'accountingHelpReply.js');

		$attributes = $reply ? 'class="util-block mt-1" onrender="CompanyAccountingHelpReply.focus(this)"' : 'class="util-block mt-1 hide"';

		return '<div id="accounting-help-reply" '.$attributes.'>'.$form.'</div>';

	}

	/**
	 * Côté structure, le message part aussitôt : il n'y a pas de brouillon.
	 */
	private function getStructureMessageForm(\structure\Structure $eStructure): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/company/accountingHelp:doCreateMessage', $eStructure), ['id' => 'accounting-help-message', 'binary' => TRUE]);

			$h .= $form->dynamicGroup(new \help\Message(), 'content');
			$h .= $form->group(
				s("Documents"),
				$form->file('files[]', ['multiple' => 'multiple'])
			);

			$h .= $form->group(
				content: $form->submit(s("Envoyer"))
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Côté équipe, le message s'enregistre en brouillon, et part à l'envoi.
	 */
	private function getTeamMessageForm(AccountingHelp $eAccountingHelp): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/data/admin/accountingHelp:doCreateMessage', ['id' => 'accounting-help-message', 'binary' => TRUE]);

			$h .= $form->hidden('id', $eAccountingHelp);
			$h .= $form->dynamicGroup(new \help\Message(), 'content', function(\PropertyDescriber $d) {
				$d->label = s("Message");
			});
			$h .= $form->group(
				s("Documents"),
				$form->file('files[]', ['multiple' => 'multiple'])
			);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return $h;

	}

	public function getTeamHeader(\structure\Structure $eStructure, AccountingHelp $eAccountingHelp): string {

		$context = '#'.$eStructure['id'].' · '.s("demande déposée le {date} par {user}", [
			'date' => \util\DateUi::numeric($eAccountingHelp['createdAt'], \util\DateUi::DATE_HOUR_MINUTE),
			'user' => \user\UserUi::name($eAccountingHelp['user']),
		]).self::getSoftwareContext($eAccountingHelp).self::getStatusContext($eAccountingHelp);

		return \main\DesignUi::getPageHeader(\structure\StructureUi::getAdminName($eStructure), context: $context, state: $this->getStatusMenu($eAccountingHelp), back: '/data/admin/accountingHelp');

	}

	private static function getStatusContext(AccountingHelp $eAccountingHelp): string {

		if($eAccountingHelp['statusAt'] === NULL) {
			return '';
		}

		$since = s("{status} depuis le {date} à {time}", [
			'status' => self::p('status')->values[$eAccountingHelp['status']],
			'date' => \util\DateUi::numeric($eAccountingHelp['statusAt'], \util\DateUi::DAY_MONTH),
			'time' => \util\DateUi::numeric($eAccountingHelp['statusAt'], \util\DateUi::TIME_HOUR_MINUTE),
		]);

		if($eAccountingHelp['statusBy']->empty()) {
			return '<br/>'.s("{since}, à la réponse de la structure", ['since' => $since]);
		}

		return '<br/>'.s("{since}, par {user}", ['since' => $since, 'user' => \user\UserUi::name($eAccountingHelp['statusBy'])]);

	}

	private function getStatusMenu(AccountingHelp $eAccountingHelp): string {

		$h = '<a data-dropdown="bottom-start" class="btn btn-badge btn-sm badge badge-'.self::getStatusTint($eAccountingHelp['status']).' dropdown-toggle">'.self::p('status')->values[$eAccountingHelp['status']].'</a>';
		$h .= '<div class="dropdown-list">';

			foreach([AccountingHelp::WAITING, AccountingHelp::PROCESSING, AccountingHelp::INCOMPLETE, AccountingHelp::DONE] as $status) {

				if($status === $eAccountingHelp['status']) {
					continue;
				}

				$h .= '<a data-ajax="/data/admin/accountingHelp:doUpdateStatus" post-id="'.$eAccountingHelp['id'].'" post-status="'.$status.'" class="dropdown-item">';
					$h .= \Asset::icon('arrow-right').'  <span class="badge badge-'.self::getStatusTint($status).'">'.self::p('status')->values[$status].'</span>';
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	public function showForTeam(AccountingHelp $eAccountingHelp, \Collection $cMessage, int $draftsCount, \structure\Structure $eStructure, array $known, bool $reply): string {

		$url = fn(\help\File $eFile): string => '/data/admin/accountingHelp:download?accountingHelp='.$eFile['accountingHelp']['id'].'&id='.$eFile['id'];

		$h = '<div id="accounting-help-request">';

			$h .= '<div class="util-block mt-2">'.$this->getKnown($eStructure, $known).'</div>';

			$h .= \main\DesignUi::getTitle('h3', s("Échanges").($cMessage->empty() ? '' : ' '.\main\DesignUi::getCounter($cMessage->count())), '<div><a onclick="CompanyAccountingHelpReply.toggle()" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Écrire à la structure").'</a></div>', 'mt-2');

			if($cMessage->notEmpty()) {
				$h .= $this->getThread($cMessage, $url, \help\Message::TEAM);
			}

			$h .= $this->getReply($this->getTeamMessageForm($eAccountingHelp), $reply);

			if($draftsCount > 0) {
				$h .= '<div class="mt-1"><a href="/data/admin/accountingHelp:send?id='.$eAccountingHelp['id'].'" class="btn btn-primary">'.\Asset::icon('send').' '.p("Envoyer le message à la structure", "Envoyer les {value} messages à la structure", $draftsCount).'</a></div>';
			}

			$h .= $this->getRequest($eAccountingHelp, $url);

		$h .= '</div>';

		return $h;

	}

	private function getKnown(\structure\Structure $eStructure, array $known): string {

		$eFinancialYear = $known['eFinancialYear'];

		$h = '<dl class="util-presentation util-presentation-2">';

			$h .= '<dt>'.s("Forme juridique").'</dt>';
			$h .= '<dd>'.(($eStructure['legalCategory'] === NULL) ? s("Non renseignée") : \structure\StructureUi::getLegalCategories()[$eStructure['legalCategory']]).'</dd>';

			$h .= '<dt>'.s("Exercice ouvert").'</dt>';
			$h .= '<dd>'.($eFinancialYear->empty() ? s("Aucun") : $this->getKnownFinancialYear($eFinancialYear)).'</dd>';

			$h .= '<dt>'.s("Banque").'</dt>';
			$h .= '<dd>'.$this->getKnownBank($known['cBankAccount'], $known['cashflowFirstDate']).'</dd>';

			$h .= '<dt>'.s("Cahier de caisse").'</dt>';

			if($known['cRegister']->empty()) {
				$h .= '<dd>'.s("Aucun").'</dd>';
			} else {
				$h .= '<dd>'.implode('<br/>', $known['cRegister']->makeArray(fn($eRegister) => \cash\RegisterUi::getName($eRegister))).'</dd>';
			}

		$h .= '</dl>';

		return $h;

	}

	private function getKnownFinancialYear(\financialYear\FinancialYear $eFinancialYear): string {

		$format = $eFinancialYear->overlapsYears() ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH;

		$values = [
			\financialYear\FinancialYearUi::getYear($eFinancialYear),
			s("du {start} au {end}", [
				'start' => \util\DateUi::numeric($eFinancialYear['startDate'], $format),
				'end' => \util\DateUi::numeric($eFinancialYear['endDate'], $format),
			]),
			lcfirst(\financialYear\FinancialYearUi::p('taxSystem')->values[$eFinancialYear['taxSystem']]),
			mb_strtolower(\help\YearUi::p('accountingMode')->values[match($eFinancialYear['accountingMode']) {
				\financialYear\FinancialYear::ACCOUNTING => \help\Year::ACCOUNTING,
				\financialYear\FinancialYear::CASH_RECEIPTS => \help\Year::CASH_RECEIPTS,
			}]),
		];

		if($eFinancialYear['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING) {
			$values[] = mb_strtolower(\help\YearUi::p('accountingType')->values[match($eFinancialYear['accountingType']) {
				\financialYear\FinancialYear::CASH => \help\Year::CASH,
				\financialYear\FinancialYear::ACCRUAL => \help\Year::ACCRUAL,
			}]);
		}

		if($eFinancialYear['gaecFormat'] !== NULL) {
			$values[] = \financialYear\FinancialYearUi::p('gaecFormat')->values[$eFinancialYear['gaecFormat']];
		}

		if($eFinancialYear['associates'] !== NULL) {
			$values[] = p("{value} associé·e", "{value} associé·e·s", $eFinancialYear['associates']);
		}

		return implode(', ', $values);

	}

	private function getKnownBank(\Collection $cBankAccount, ?string $cashflowFirstDate): string {

		if($cBankAccount->empty()) {
			return s("Aucun compte");
		}

		$accounts = [];

		foreach($cBankAccount as $eBankAccount) {

			$account = encode(new \bank\BankAccountUi()->getName($eBankAccount));

			if($eBankAccount['enableBankingAccountId'] !== NULL) {
				$account .= ', '.s("connecté");
			}

			$accounts[] = $account;

		}

		$h = implode('<br/>', $accounts);

		if($cashflowFirstDate !== NULL) {
			$h .= '<br/>'.s("Opérations depuis le {value}", \util\DateUi::numeric($cashflowFirstDate));
		}

		return $h;

	}

	public function send(\structure\Structure $eStructure, AccountingHelp $eAccountingHelp, \Collection $cMessage, \Collection $cMember): \Panel {

		\Asset::js('company', 'accountingHelpSend.js');

		$consequences = [
			['icon' => 'chat-left-text', 'text' => p("<b>Le message</b> paraîtra sur la page de la demande.", "Les <b>{value} messages</b> paraîtront sur la page de la demande.", $cMessage->count())],
		];

		if($cMember->notEmpty()) {

			$names = $cMember->makeArray(fn(\structure\Member $eMember) => '<b>'.\user\UserUi::name($eMember['user']).'</b>');
			$last = array_pop($names);

			$consequences[] = ['icon' => 'envelope', 'text' => p("{list} recevra l'e-mail ci-dessous.", "{list} recevront l'e-mail ci-dessous.", $cMember->count(), ['list' => ($names === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $names), 'last' => $last])])];

		} else {
			$consequences[] = ['icon' => 'envelope', 'text' => s("Aucun administrateur ni comptable de la structure n'a d'adresse e-mail, aucun e-mail ne partira.")];
		}

		$h = \main\DesignUi::getWeigh('info', 'send', NULL, NULL, $consequences, [s("Les messages déjà envoyés ne repartent pas.")], NULL);

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax('/data/admin/accountingHelp:doSend', ['id' => 'accounting-help-send', 'class' => 'panel-dialog']);

			$h .= $form->hidden('id', $eAccountingHelp);

			foreach($cMessage as $eMessage) {
				$h .= $form->hidden('messages['.$eMessage['id'].']', $eMessage['updatedAt']);
			}

			$statuses = [AccountingHelp::INCOMPLETE, AccountingHelp::PROCESSING, AccountingHelp::DONE];

			$h .= $form->group(
				s("Ensuite, la demande passe à"),
				$form->radios('status', array_combine($statuses, array_map(fn(string $status) => self::p('status')->values[$status], $statuses)), AccountingHelp::INCOMPLETE, [
					'columns' => 3,
					'required' => TRUE,
					'onchange' => 'CompanyAccountingHelpSend.changeStatus(this)',
				])
			);

			foreach($statuses as $status) {

				[$subject, , $html] = $this->getStructureMail($eAccountingHelp, $status, $eStructure, $cMessage);

				$h .= '<div data-mail="'.$status.'"'.($status === AccountingHelp::INCOMPLETE ? '' : ' class="hide"').'>';
					$h .= \main\DesignUi::getTitle('h3', s("L'e-mail"), class: 'mt-2');
					$h .= '<dl class="util-presentation mb-1">';
						$h .= '<dt>'.s("Objet").'</dt>';
						$h .= '<dd>'.encode($subject).'</dd>';
					$h .= '</dl>';
					$h .= '<iframe class="accounting-help-mail" srcdoc="'.encode($html).'" onload="CompanyAccountingHelpSend.fit(this)"></iframe>';
				$h .= '</div>';

			}

		$dialogClose = $form->close();

		return new \Panel(
			id: 'panel-accounting-help-send',
			title: s("Envoyer à la structure"),
			subTitle: \structure\StructureUi::getAdminName($eStructure),
			dialogOpen: $dialogOpen,
			dialogClose: $dialogClose,
			body: $h,
			footer: $form->submit(\Asset::icon('send').' '.s("Envoyer"))
		);

	}

	public function updateTeamMessage(\structure\Structure $eStructure, \help\Message $eMessage): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/data/admin/accountingHelp:doUpdateMessage', ['id' => 'accounting-help-message']);

			$h .= $form->hidden('accountingHelp', $eMessage['accountingHelp']);
			$h .= $form->hidden('id', $eMessage);
			$h .= $form->dynamicGroup($eMessage, 'content', function(\PropertyDescriber $d) {
				$d->label = s("Message");
			});

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-accounting-help-message',
			title: s("Modifier le message"),
			subTitle: \structure\StructureUi::getAdminName($eStructure),
			body: $h
		);

	}

	public function create(\structure\Structure $eStructure, \help\Year $eYear, \financialYear\FinancialYear $eFinancialYear, ?string $origin, array $featureOffer, bool $tosFeature = FALSE): string {

		\Asset::css('main', 'onboarding.css');
		\Asset::css('company', 'company.css');
		\Asset::js('main', 'onboarding.js');
		\Asset::js('company', 'accountingHelp.js');

		if($eStructure->acceptRealService() === FALSE) {
			return \structure\StructureUi::getRealServiceInfo(self::getRealServiceRefusal());
		}

		$h = '';

		// La carte de `getLocked()`, au-dessus d'un formulaire qui reste à remplir et ne s'envoie pas.
		if($eStructure['hasAccountingHelp'] === FALSE) {
			$h .= '<div class="mb-2">'.$this->getLocked($eStructure, $featureOffer).'</div>';
		}

		$form = new \util\FormUi();

		$texts = [
			'year' => s("Exercice {value}", '__value__'),
			'yearEmpty' => s("Exercice sans date de fin"),
			'modes' => [
				\help\Year::ACCOUNTING => s("plan comptable"),
				\help\Year::CASH_RECEIPTS => s("livre des recettes"),
			],
			'types' => [
				\help\Year::CASH => s("trésorerie"),
				\help\Year::ACCRUAL => s("engagement"),
			],
			'fecMissing' => s("FEC à déposer"),
			'fecIn' => s("Dans {value}", '__value__'),
			'archive' => s("Archive de {year}, {name}", ['year' => '__year__', 'name' => '__name__']),
			'yearsOne' => s("{value} exercice", '__value__'),
			'yearsMany' => s("{value} exercices", '__value__'),
			'documentsOne' => s("{value} document", '__value__'),
			'documentsMany' => s("{value} documents", '__value__'),
			'files' => [
				\help\File::ASSET => s("Immobilisations"),
				\help\File::GRANT => s("Subventions"),
				\help\File::ACCOUNTING => s("Dossiers comptables"),
			],
			'maxFiles' => \help\FileLib::MAX_FILES,
			'maxTotalSize' => \help\FileLib::MAX_TOTAL_SIZE,
			'tooMany' => AlertUi::getError('AccountingHelp::tooMany', []),
			'tooBig' => AlertUi::getError('AccountingHelp::tooBig', []),
		];

		$h .= '<div class="onboarding" onrender="CompanyAccountingHelp.start(this)">';

			$h .= '<div class="onboarding-header">';
				$h .= '<p class="onboarding-header-text accounting-help-intro">'.s("Déposez ce que vous a remis votre cabinet, nous reprenons votre comptabilité dans {siteName}.").'</p>';
			$h .= '</div>';

			$h .= $form->openAjax(\structure\StructureUi::urlConnected('/company/accountingHelp:doCreate', $eStructure), [
				'id' => 'accounting-help',
				'class' => 'util-card onboarding-panel',
				'binary' => TRUE,
				'data-check' => \structure\StructureUi::urlConnected('/company/accountingHelp:checkStep', $eStructure),
				'data-texts' => json_encode($texts),
			]);

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('origin', $origin);

				$h .= '<div class="onboarding-steps">';
					$h .= $this->getProgress();
					$h .= $this->getStepYears($form, $eYear, $eFinancialYear);
					$h .= $this->getStepDocuments($form, $eStructure, $tosFeature);
				$h .= '</div>';

				$h .= $this->getPreview($eStructure, $eFinancialYear);

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	protected function getProgress(): string {

		$names = [
			1 => s("Vos exercices"),
			2 => s("Vos documents"),
		];

		$h = '<div class="onboarding-progress">';

			$h .= '<div class="onboarding-stepper">';
				foreach(array_keys($names) as $step) {
					$h .= '<span data-step="'.$step.'"'.($step === 1 ? ' class="is-current"' : '').'></span>';
				}
			$h .= '</div>';

			$h .= '<div class="onboarding-progress-label onboarding-progress-names">';
				foreach($names as $step => $name) {
					$h .= '<span data-onboarding-name="'.$step.'"'.($step === 1 ? ' class="is-current"' : '').'>'.$name.'</span>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getStepYears(\util\FormUi $form, \help\Year $eYear, \financialYear\FinancialYear $eFinancialYear): string {

		$eAccountingHelp = $eYear['accountingHelp'];

		$help = s("Un FEC par exercice clos, tel que votre cabinet vous l'a remis, et le bilan et le compte de résultat si vous les avez.");

		$h = '<section class="onboarding-step is-current" data-step="1">';

			$h .= '<h2>'.s("Quels exercices reprenons-nous ?").'</h2>';
			$h .= '<p class="onboarding-help">'.$help.'</p>';

			$h .= '<div class="onboarding-field" data-wrapper="software softwareOther">';
				$h .= '<label class="onboarding-field-label" for="accounting-help-software">'.self::p('software')->label.'</label>';
				$h .= $form->dynamicField($eAccountingHelp, 'software', function(\PropertyDescriber $d) {
					$d->attributes['id'] = 'accounting-help-software';
				});
				$h .= $form->dynamicField($eAccountingHelp, 'softwareOther', function(\PropertyDescriber $d) {
					$d->attributes['class'] = 'mt-1 hide';
					$d->attributes['data-accounting-help-software-other'] = '';
				});
				$h .= '<div class="form-info hide" data-accounting-help-software-doc="'.AccountingHelp::ISTEA.'">'.\learning\HelpUi::getLinkOpening(\learning\HelpUi::url('compta-istea'), blank: TRUE).s("Exporter vos FEC depuis ISTEA").'</a></div>';
			$h .= '</div>';

			$h .= '<div class="onboarding-rows mt-2">';
				$h .= $this->getYearRow($form, $eYear, '0');
			$h .= '</div>';
			$h .= '<div><a class="btn btn-outline-primary mt-1" data-accounting-help-add>'.\Asset::icon('plus-circle').' '.s("Ajouter un exercice").'</a></div>';
			$h .= '<template data-accounting-help-template>'.$this->getYearRow($form, $eYear, '__i__').'</template>';

			$h .= '<div class="onboarding-footer">';
				$h .= '<div class="onboarding-footer-main">';
					$h .= '<a class="btn btn-primary" data-onboarding-next>'.s("Continuer").' '.\Asset::icon('arrow-right').'</a>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</section>';

		return $h;

	}

	/**
	 * Les ids sont posés d'après l'index : celui que FormUi tire au hasard serait rendu une fois dans
	 * le gabarit, puis recopié à l'identique sur chaque ligne ajoutée.
	 */
	protected function getYearRow(\util\FormUi $form, \help\Year $eYear, string $index): string {

		$isMicro = ($eYear['taxSystem'] === NULL or $eYear->isMicro());

		$h = '<div class="util-card onboarding-row" data-index="'.$index.'">';

			$h .= '<div class="onboarding-row-main">';
				$h .= '<div class="onboarding-field-name">';
					$h .= '<div class="onboarding-field" data-wrapper="fec['.$index.'] fecArchive['.$index.']">';
						$h .= '<label class="onboarding-field-label" for="accounting-help-fec-'.$index.'">'.s("FEC de l'exercice").'</label>';
						$h .= $form->file('fec['.$index.']', ['id' => 'accounting-help-fec-'.$index, 'accept' => '.txt,.csv,.xml,.zip']);
						$h .= $form->select('fecArchive['.$index.']', [], attributes: ['class' => 'hide', 'disabled' => 'disabled', 'required' => TRUE]);
						$h .= $form->checkbox(NULL, attributes: [
							'data-accounting-help-archive' => '',
							'callbackLabel' => fn(string $input) => $input.' '.s("Dans l'archive d'un autre exercice"),
							'callbackFieldAttributes' => ['class' => 'mt-1 hide'],
						]);
					$h .= '</div>';
					$h .= '<div class="onboarding-field mt-1" data-wrapper="financialStatements['.$index.']">';
						$h .= '<label class="onboarding-field-label" for="accounting-help-financialStatements-'.$index.'">'.self::getFileLabel(\help\File::FINANCIAL_STATEMENTS).'</label>';
						$h .= $form->file('financialStatements['.$index.'][]', ['id' => 'accounting-help-financialStatements-'.$index, 'multiple' => 'multiple', 'accept' => '.pdf']);
					$h .= '</div>';
				$h .= '</div>';
				$h .= '<a class="btn btn-only-icon btn-sm btn-outline-danger" data-onboarding-remove-row>'.\Asset::icon('x-lg').'</a>';
			$h .= '</div>';

			$h .= '<div class="onboarding-row-details">';

				$h .= $this->getYearField($form, $eYear, 'endDate', $index);
				$h .= $this->getYearField($form, $eYear, 'taxSystem', $index, dCallback: function(\PropertyDescriber $d) use($eYear) {
					// Les réels hors bénéfice agricole ne se proposent qu'aux structures de leur liste
					if(\financialYear\FinancialYear::isTaxSystemGeneralOpen() === FALSE) {
						foreach([\help\Year::REEL_SIMPLIFIE_GENERAL, \help\Year::REEL_NORMAL_GENERAL] as $taxSystem) {
							if($eYear['taxSystem'] !== $taxSystem) {
								unset($d->values[$taxSystem]);
							}
						}
					}
				});
				$h .= $this->getYearField($form, $eYear, 'accountingMode', $index, hidden: ($eYear['taxSystem'] === NULL), dCallback: function(\PropertyDescriber $d) use($isMicro) {
					$d->attributes['class'] = $isMicro ? '' : 'hide';
					$d->after = '<div data-accounting-help-mode-forced class="'.($isMicro ? 'hide' : '').'">'.s("Plan comptable").'<p class="util-annotation mb-0">'.s("Imposé par votre régime.").'</p></div>';
				});

				// Le type ne se choisit qu'au plan comptable, et le réel normal impose l'engagement : mêmes
				// règles qu'à la création d'un exercice (`help\Year::properties()`).
				$isReelNormal = in_array($eYear['taxSystem'], [\help\Year::BA_REEL_NORMAL, \help\Year::REEL_NORMAL_GENERAL], TRUE);
				$isAccounting = ($eYear['taxSystem'] !== NULL and ($isMicro === FALSE or $eYear['accountingMode'] === \help\Year::ACCOUNTING));

				$h .= $this->getYearField($form, $eYear, 'accountingType', $index, hidden: ($isAccounting === FALSE), dCallback: function(\PropertyDescriber $d) use($isReelNormal) {
					$d->attributes['class'] = $isReelNormal ? 'hide' : '';
					$d->after = '<div data-accounting-help-type-forced class="'.($isReelNormal ? '' : 'hide').'">'.s("Engagement").'<p class="util-annotation mb-0">'.s("Imposé par votre régime.").'</p></div>';
				});

				if($eYear->isGaec()) {
					$h .= $this->getYearField($form, $eYear, 'gaecFormat', $index);
					$h .= $this->getYearField($form, $eYear, 'associates', $index);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getYearField(\util\FormUi $form, \help\Year $eYear, string $property, string $index, bool $hidden = FALSE, ?\Closure $dCallback = NULL): string {

		$id = 'accounting-help-'.$property.'-'.$index;

		$h = '<div class="onboarding-field'.($hidden ? ' hide' : '').'" data-wrapper="'.$property.'['.$index.']">';
			$h .= '<label class="onboarding-field-label" for="'.$id.'">'.\help\YearUi::p($property)->label.'</label>';
			$h .= $form->dynamicField($eYear, $property.'['.$index.']', function(\PropertyDescriber $d) use($id, $dCallback) {

				if($dCallback !== NULL) {
					$dCallback($d);
				}

				$d->attributes['id'] = $id;

			});
		$h .= '</div>';

		return $h;

	}

	protected function getStepDocuments(\util\FormUi $form, \structure\Structure $eStructure, bool $tosFeature): string {

		$h = '<section class="onboarding-step" data-step="2">';

			$h .= '<h2>'.s("Avez-vous d'autres documents ?").'</h2>';
			$h .= '<p class="onboarding-help">'.s("Tout ce qui nous aide à reprendre vos immobilisations et vos subventions.").'</p>';

			foreach(\help\FileLib::TYPES_OTHER as $position => $type) {

				$h .= '<div class="onboarding-field'.($position > 0 ? ' mt-1' : '').'" data-wrapper="'.$type.'">';
					$h .= '<label class="onboarding-field-label" for="accounting-help-'.$type.'">'.self::getFilesLabel($type).'</label>';
					$h .= $form->file($type.'[]', [
						'id' => 'accounting-help-'.$type,
						'multiple' => 'multiple',
						'accept' => '.pdf,.csv,.txt,.xls,.xlsx,.zip',
						'data-accounting-help-files' => $type,
					]);
				$h .= '</div>';

			}

			$h .= '<div class="onboarding-footer">';
				$h .= '<div class="onboarding-footer-main">';
					$h .= $form->submit(\Asset::icon('send').' '.s("Envoyer ma demande"), $eStructure['hasAccountingHelp']
						? ['class' => 'btn btn-primary', 'data-accounting-help-submit' => '']
						: ['class' => 'btn btn-primary disabled', 'disabled' => 'disabled']
					);
				$h .= '</div>';
			$h .= '</div>';

			if($tosFeature) {
				$h .= new \user\TosUi()->getFeature(\user\Tos::ACCOUNTING_HELP);
			}

		$h .= '</section>';

		return $h;

	}

	protected function getPreview(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$h = '<aside class="onboarding-preview">';

			$h .= $this->getPreviewStructure($eStructure, $eFinancialYear);

			$h .= '<div class="onboarding-preview-header hide" data-accounting-help-header>';
				$h .= '<span class="onboarding-preview-title">'.s("Votre demande").'</span>';
				$h .= '<span class="onboarding-preview-summary" data-accounting-help-summary></span>';
			$h .= '</div>';

			$h .= '<div class="onboarding-preview-body" data-accounting-help-preview></div>';

			$h .= '<div class="util-card onboarding-tip">';
				$h .= \Asset::icon('info-circle');
				$h .= '<div>';
					$h .= '<span data-onboarding-tip="1" class="is-current"><b>'.s("Combien d'exercices reprendre ?").'</b>'.s("Au moins le dernier exercice clos, à partir duquel vos immobilisations et vos soldes de départ redémarreront en comptabilité sur Ouvretaferme.").'</span>';
					$h .= '<span data-onboarding-tip="2"><b>'.s("Il vous manque un document ?").'</b>'.s("Envoyez ce que vous avez. Ce qui manque, l'équipe vous le demandera sur la page de votre demande.").'</span>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</aside>';

		return $h;

	}

	/**
	 * Les liens de réglage s'ouvrent dans un nouvel onglet : quitter la page viderait les champs de
	 * fichier, qu'aucun navigateur ne laisse repeupler.
	 */
	protected function getPreviewStructure(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$values = '';
		$links = [];

		if($eStructure['legalCategory'] !== NULL) {
			$values .= '<dt>'.s("Forme juridique").'</dt>';
			$values .= '<dd>'.\structure\StructureUi::getLegalCategories()[$eStructure['legalCategory']].'</dd>';
			$links[] = '<a href="'.\structure\StructureUi::urlStructureGeneral($eStructure).'" target="_blank">'.s("Modifier la structure").'</a>';
		}

		if($eFinancialYear->notEmpty()) {

			$year = \financialYear\FinancialYearUi::getYear($eFinancialYear);

			$values .= '<dt>'.s("Exercice ouvert").'</dt>';
			$values .= '<dd>'.match($eFinancialYear['accountingMode']) {
				\financialYear\FinancialYear::ACCOUNTING => s("{year}, {taxSystem}, plan comptable, {accountingType}", [
					'year' => $year,
					'taxSystem' => lcfirst(\financialYear\FinancialYearUi::p('taxSystem')->values[$eFinancialYear['taxSystem']]),
					'accountingType' => match($eFinancialYear['accountingType']) {
						\financialYear\FinancialYear::CASH => s("trésorerie"),
						\financialYear\FinancialYear::ACCRUAL => s("engagement"),
					},
				]),
				\financialYear\FinancialYear::CASH_RECEIPTS => s("{year}, {taxSystem}, livre des recettes", [
					'year' => $year,
					'taxSystem' => lcfirst(\financialYear\FinancialYearUi::p('taxSystem')->values[$eFinancialYear['taxSystem']]),
				]),
			}.'</dd>';
			$links[] = '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:update', $eStructure).'&id='.$eFinancialYear['id'].'" target="_blank">'.s("Modifier l'exercice {value}", $year).'</a>';

		}

		if($values === '') {
			return '';
		}

		$h = '<div class="onboarding-preview-header">';
			$h .= '<span class="onboarding-preview-title">'.s("Votre structure").'</span>';
		$h .= '</div>';

		$h .= '<div class="onboarding-preview-body">';
			$h .= '<div class="util-card">';
				$h .= '<dl class="util-presentation util-presentation-1">'.$values.'</dl>';
				$h .= '<p class="mt-1 mb-0">'.implode(' · ', $links).'</p>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La barre de recherche de l'écran de suivi, bâtie comme celle des autres écrans
	 * d'administration : un filtre, le bouton de recherche, la croix qui le lève, et le compte.
	 */
	public function getSearchForm(?string $selected, int $count): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/data/admin/accountingHelp', ['method' => 'get', 'class' => 'util-search']);

			// L'option vide est posée par le framework : lui donner son libellé plutôt que
			// d'ajouter une entrée, sinon les deux coexistent.
			$h .= $form->searchField($form->select('status', self::p('status')->values, $selected, ['placeholder' => s("Tous les états")]));

			$h .= $form->searchSubmit('/data/admin/accountingHelp', $selected !== NULL, $count);

		$h .= $form->close();

		return $h;

	}

	public function displayForAdmin(\Collection $cAccountingHelp): string {

		if($cAccountingHelp->empty()) {
			return '<div class="util-empty">'.s("Aucune demande.").'</div>';
		}

		$h = '<div class="util-overflow-sm">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Structure").'</th>';
						$h .= '<th>'.self::p('user')->label.'</th>';
						$h .= '<th class="text-center">'.s("Déposée le").'</th>';
						$h .= '<th>'.s("Dernier échange").'</th>';
						$h .= '<th class="text-center">'.self::p('status')->label.'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cAccountingHelp as $eAccountingHelp) {

						$h .= '<tr>';

							$h .= '<td>';
								$h .= '<a href="/data/admin/accountingHelp/'.$eAccountingHelp['id'].'"><b>'.\structure\StructureUi::getAdminName($eAccountingHelp['structure']).'</b></a>';
								$h .= '<br /><span class="color-muted">#'.$eAccountingHelp['structure']['id'].'</span>';
							$h .= '</td>';

							$h .= '<td>'.$eAccountingHelp['user']->getName().'</td>';
							$h .= '<td class="text-center td-min-content">'.\util\DateUi::numeric($eAccountingHelp['createdAt'], \util\DateUi::DATE_HOUR_MINUTE).'</td>';
							$h .= '<td class="td-min-content">'.self::getLastSent($eAccountingHelp).'</td>';
							$h .= '<td class="text-center">'.self::getStatusBadge($eAccountingHelp['status']).'</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	private static function getLastSent(AccountingHelp $eAccountingHelp): string {

		if($eAccountingHelp['lastSentSide'] === NULL) {
			return '';
		}

		$date = \util\DateUi::numeric($eAccountingHelp['lastSentAt'], \util\DateUi::DAY_MONTH);

		$text = match($eAccountingHelp['lastSentSide']) {
			\help\Message::STRUCTURE => s("Réponse de la structure, {date}", ['date' => $date]),
			\help\Message::TEAM => s("Message de l'équipe, {date}", ['date' => $date]),
		};

		return $eAccountingHelp['unread'] ? '<b>'.$text.'</b>' : $text;

	}

	/**
	 * Neutralise ce que Discord lirait comme du Markdown.
	 *
	 * Un crochet dans un nom couperait le lien en deux, un souligné mettrait la moitié du nom en
	 * italique. Mesuré sur le parc : aucun nom de structure ne porte de crochet aujourd'hui, mais
	 * douze portent un souligné.
	 */
	public static function escapeMarkdown(string $value): string {

		return str_replace(['\\', '[', ']', '*', '_', '`', '~'], ['\\\\', '\\[', '\\]', '\\*', '\\_', '\\`', '\\~'], $value);

	}

	/**
	 * Le message Discord, doublon volontaire de l'email : un salon se lit d'un coup d'œil là où une
	 * boîte aux lettres se dépouille. Discord parle Markdown et non HTML, d'où le lien entre crochets.
	 *
	 * @return array{0: string, 1: array} contenu et blocs enrichis, au format attendu par le webhook
	 */
	public function getRequestDiscord(AccountingHelp $eAccountingHelp, \structure\Structure $eStructure, \Collection $cFile): array {

		$urlStructure = \Lime::getUrl().'/structure/admin/?id='.$eStructure['id'];
		$urlRequests = \Lime::getUrl().'/data/admin/accountingHelp';

		$content = '🧾 '.s("La structure {structure} demande de l'aide pour initialiser sa comptabilité", [
			'structure' => '**['.self::escapeMarkdown($eStructure['name']).']('.$urlStructure.')**',
		]);

		// Les noms des fichiers déposés ne partent pas : ils portent ce que leur auteur y a mis.
		$files = [];

		foreach($cFile as $eFile) {
			$files[] = '• **'.self::getFileLabel($eFile['type']).'**';
		}

		$embed = [
			'title' => s("Voir les demandes"),
			'url' => $urlRequests,
			'color' => 3447003, // bleu
			'fields' => [
				[
					'name' => s("Documents fournis"),
					'value' => $files ? implode("\n", $files) : s("Aucun"),
					'inline' => FALSE,
				],
			],
		];

		return [$content, [$embed]];

	}

	/**
	 * Le message d'une structure, adressé à l'équipe par le même gabarit que la demande.
	 *
	 * @return array{0: string, 1: string, 2: string} sujet, corps texte, corps HTML
	 */
	public function getMessageMail(AccountingHelp $eAccountingHelp, \help\Message $eMessage, \structure\Structure $eStructure, \user\User $eUser): array {

		$subject = s("Message de {structure} sur sa demande d'aide comptable", ['structure' => $eStructure['name']]);

		$content = '<p>'.s("Une structure a écrit sur sa demande d'aide comptable.").'</p>';

		$facts = [
			s("Structure") => encode($eStructure['name']).' (#'.$eStructure['id'].')',
			// decode() : getName() rend du HTML échappé, que le gabarit réencode juste après.
			s("Écrit par") => encode(decode($eUser->getName())),
			s("Adresse e-mail") => encode($eUser['email'] ?? s("adresse inconnue")),
			s("État de la demande") => self::p('status')->values[$eAccountingHelp['status']],
		];

		return \mail\InternalUi::format(
			$subject,
			$content,
			facts: $facts,
			quote: \help\MessageUi::getContent($eMessage),
			buttonLabel: s("Voir la demande"),
			buttonUrl: \Lime::getUrl().'/data/admin/accountingHelp'
		);

	}

	public function getStructureMail(AccountingHelp $eAccountingHelp, string $status, \structure\Structure $eStructure, \Collection $cMessage): array {

		$name = '<b>'.encode($eStructure['name']).'</b>';

		[$subject, $title, $text, $buttonLabel] = match($status) {
			AccountingHelp::INCOMPLETE => [
				s("Votre demande d'aide comptable attend votre réponse"),
				s("Votre demande d'aide attend votre réponse"),
				s("L'équipe Ouvretaferme a besoin de vous pour continuer la reprise de la comptabilité de {structure}.", ['structure' => $name]),
				s("Répondre sur Ouvretaferme"),
			],
			AccountingHelp::PROCESSING => [
				s("Votre demande d'aide comptable est en cours"),
				s("Votre demande d'aide est en cours"),
				s("L'équipe Ouvretaferme poursuit la reprise de la comptabilité de {structure}.", ['structure' => $name]),
				s("Répondre sur Ouvretaferme"),
			],
			AccountingHelp::DONE => [
				s("Votre demande d'aide comptable est traitée"),
				s("Votre demande d'aide est traitée"),
				s("L'équipe Ouvretaferme a terminé la reprise de la comptabilité de {structure}.", ['structure' => $name]),
				s("Voir ma demande"),
			],
		};

		return \main\MailSoftwareUi::format(
			$subject,
			'<p>'.s("Bonjour,").'</p><p>'.$text.'</p>',
			heroTitle: $title,
			facts: [
				s("Demande déposée le") => \util\DateUi::numeric($eAccountingHelp['createdAt'], \util\DateUi::DATE),
				s("État") => self::p('status')->values[$status],
			],
			quote: implode('<br/><br/>', $cMessage->makeArray(fn(\help\Message $eMessage) => \help\MessageUi::getContent($eMessage))),
			buttonLabel: $buttonLabel,
			buttonUrl: \Lime::getUrl().\structure\StructureUi::urlBase($eStructure).'/company/accountingHelp'
		);

	}

	/**
	 * Le message adressé à l'équipe, en texte et en HTML.
	 *
	 * Rendu ici et non dans le Lib : produire du texte affichable est le travail de la présentation.
	 *
	 * Habillé par mail\InternalUi, le gabarit des messages que le produit adresse à l'équipe :
	 * ni le pied de page du gabarit produit, qui renverrait l'équipe vers sa propre documentation,
	 * ni la bannière de main\MailStructureUi, qui suppose une ferme écrivant à ses clients.
	 *
	 * @return array{0: string, 1: string, 2: string} sujet, corps texte, corps HTML
	 */
	public function getRequestMail(AccountingHelp $eAccountingHelp, \structure\Structure $eStructure, \user\User $eUser, \Collection $cFile, bool $tooHeavy = FALSE): array {

		$subject = s("Demande d'aide à l'initialisation de comptabilité pour {structure}", ['structure' => $eStructure['name']]);

		// Absolue : l'email se lit hors du site.
		$urlRequests = \Lime::getUrl().'/data/admin/accountingHelp';

		$date = \util\DateUi::numeric($eAccountingHelp['createdAt'], \util\DateUi::DATE_HOUR_MINUTE);
		$email = $eUser['email'] ?? s("adresse inconnue");

		$attachments = $tooHeavy
			? s("Les pièces sont trop lourdes pour être jointes à ce message. Elles se téléchargent depuis l'écran de suivi des demandes.")
			: s("Les pièces sont jointes à ce message.");

		$content = '<p>'.s("Une structure demande de l'aide pour initialiser sa comptabilité.").'</p>';
		$content .= '<p>'.$attachments.'</p>';

		// Le lien vers la fiche de la structure ne va ni dans la phrase ni dans un fait : la
		// version texte d'un bloc réduit un lien à « libellé : url » au milieu de la phrase,
		// ou perd l'URL selon le bloc. Le gabarit n'a qu'un bouton, et l'écran de suivi des
		// demandes est le point d'entrée du traitement, d'où on rejoint la structure.
		$facts = [
			s("Structure") => encode($eStructure['name']).' (#'.$eStructure['id'].')',
			// decode() : getName() rend du HTML échappé, que le gabarit réencode juste après.
			s("Demandé par") => encode(decode($eUser->getName())),
			s("Adresse e-mail") => encode($email),
			s("Le") => $date,
		];

		$items = [];

		foreach($cFile as $eFile) {
			$items[] = [self::getFileLabel($eFile['type']), encode($eFile['name'])];
		}

		return \mail\InternalUi::format(
			$subject,
			$content,
			facts: $facts,
			items: ($items === []) ? NULL : $items,
			itemsLabel: s("Documents joints"),
			buttonLabel: s("Voir la demande"),
			buttonUrl: $urlRequests
		);

	}

	// La carte d'offres de tous les écrans qui refusent (décidé le 2026-11-15).
	public function getLocked(\structure\Structure $eStructure, array $featureOffer): string {

		return implode('', \structure\StructureUi::getObserverEntries(
			'getFeatureLockEntries',
			$eStructure,
			\structure\Structure::FEATURE_ACCOUNTING_HELP,
			$featureOffer,
			function(?string $offer, bool $trial = FALSE) {

				if($trial) {
					return s("Elle n'est pas comprise dans votre essai et s'ouvre avec la souscription à l'offre {offer}.", ['offer' => $offer]);
				}

				return s("Cette aide personnalisée est réservée aux abonnés.");

			},
			TRUE
		));

	}

}
?>
