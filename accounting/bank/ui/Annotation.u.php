<?php
namespace bank;

/**
 * Les annotations d'une opération bancaire, sous le libellé dans la liste des opérations et dans leur
 * section de la page de l'opération : toutes, de la plus ancienne à la plus récente (décision du
 * 2026-10-02, qui retire le lien vers les plus anciennes), avec le crayon et la corbeille au survol, et
 * le champ qui les modifie ou en ajoute une à leur place. Dans la liste, un repère les remplace quand la
 * roue du titre les masque, et ouvre sa ligne ; « Annoter » est un disque de la page (`getAction()`).
 *
 * Chaque geste renvoie le bloc de la ligne entier (`annotation.v.php`) : il ne porte que les
 * annotations d'une opération, et les annotations n'ont ainsi pas besoin d'identifiant. Le bloc
 * existe toujours, vide sans annotation ; le repère, lui, ne vit que dans `cashflow-item-details`,
 * dont la marge ne doit pas paraître sans contenu, et s'y insère ou s'en retire.
 *
 * Tous les liens de la ligne portent l'état ouvert (`open`, la ligne que le repère ou un champ
 * affiche malgré le masquage), que chaque réponse reconduit, et `readonly`
 * quand la ligne n'a pas de geste : pendant la désignation d'un règlement, la liste retire tout ce
 * qui n'y répond pas, et une ligne ouverte ne doit pas les faire revenir.
 */
class AnnotationUi {

	public function __construct() {
		\Asset::css('bank', 'annotation.css');
		\Asset::js('bank', 'annotation.js');
		\Asset::js('main', 'commentHover.js');
	}

	/**
	 * L'entrée de « Plus d'actions » qui affiche ou masque les annotations (`\account\HeaderUi::getRecord()`). Son
	 * libellé dit le geste qu'elle fait. La préférence vit dans le navigateur : le serveur rend l'entrée des
	 * annotations affichées, et c'est `onrender` qui la remet dans l'état retenu, avant la première peinture.
	 */
	public function getToggle(): string {

		$h = '<a class="dropdown-item bank-annotations-toggle"';
			$h .= ' data-text-show="'.s("Afficher les annotations").'"';
			$h .= ' data-text-hide="'.s("Masquer les annotations").'"';
			$h .= ' onclick="BankAnnotation.toggle()"';
			$h .= ' onrender="BankAnnotation.restoreToggle(this)">';
			$h .= s("Masquer les annotations");
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le repère d'une ligne dont les annotations sont masquées, à la suite des badges de
	 * `cashflow-item-details`. Il ouvre les annotations de sa ligne, puis les referme. L'espace qui le
	 * sépare du badge précédent est dans son enveloppe, pour partir avec lui quand la dernière
	 * annotation est supprimée.
	 */
	public function getMarker(Cashflow $eCashflow, bool $editable, bool $open = FALSE): string {

		$eCashflow->expects(['nAnnotation']);

		if($eCashflow['nAnnotation'] === 0) {
			return '';
		}

		$h = '<span id="bank-annotation-marker-'.$eCashflow['id'].'" class="bank-annotation-marker"> ';
			$h .= '<a data-ajax="'.$this->getRowUrl($eCashflow, $open === FALSE, $editable).'" data-ajax-method="get" class="btn btn-badge btn-xs badge">';
				$h .= \Asset::icon('chat-left-text').' '.\main\DesignUi::getCounter($eCashflow['nAnnotation']);
			$h .= '</a>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * Le bloc sous le libellé : toutes les annotations de l'opération. Une annotation en cours de
	 * modification (`$eAnnotationEditing`) prend son champ à la place de son texte, et un ajout
	 * (`$eAnnotationNew`) ouvre le sien en dernier, à la place que prendra l'annotation. Pendant
	 * l'un ou l'autre, la ligne n'a plus aucun geste.
	 *
	 * Une ligne ouverte par son repère (`$open`) ou en écriture reste affichée quand la roue masque les
	 * annotations (`annotation.css`).
	 */
	public function getRow(Cashflow $eCashflow, bool $editable, bool $open = FALSE, Annotation $eAnnotationEditing = new Annotation(), Annotation $eAnnotationNew = new Annotation()): string {

		$eCashflow->expects(['cAnnotation']);

		$writing = ($eAnnotationEditing->notEmpty() or $eAnnotationNew->notEmpty());

		$h = '<div id="bank-annotation-cashflow-'.$eCashflow['id'].'" class="bank-annotation-row'.(($open or $writing) ? ' bank-annotation-row-open' : '').'">';

			if($eCashflow['cAnnotation']->notEmpty() or $eAnnotationNew->notEmpty()) {

				$h .= '<div class="util-comment'.($editable ? ' util-comment-editable util-comment-hover' : '').' mt-1">';

					foreach($eCashflow['cAnnotation'] as $eAnnotation) {
						$h .= $this->getRowAnnotation($eAnnotation, $editable, $open, $writing, $eAnnotation->is($eAnnotationEditing));
					}

					if($eAnnotationNew->notEmpty()) {
						$h .= '<div>'.\util\DateUi::numeric(\Clock::date(), \util\DateUi::DAY_MONTH).'</div>';
						$h .= '<div>';
							$h .= $this->getAuthor($eAnnotationNew);
							$h .= $this->getCreateForm($eAnnotationNew);
						$h .= '</div>';
						$h .= $editable ? '<div></div>' : '';
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une annotation de la ligne, sur les cellules de `util-comment` : la date, puis l'auteur et le
	 * texte, puis les gestes quand la ligne en a.
	 *
	 * Un texte long est coupé à trois lignes : « Lire la suite » est rendu caché, et `annotation.js`
	 * le montre quand la coupe retient vraiment du texte, ce qu'un nombre de caractères ne sait pas
	 * dire. Il déroule le texte sur place : le texte entier est déjà dans la page. Un texte que la coupe
	 * ne retient pas repasse en ligne, et « modifiée le … » le suit sur la même ligne ; coupé, la
	 * mention reste dessous, hors de la coupe.
	 */
	private function getRowAnnotation(Annotation $eAnnotation, bool $editable, bool $open, bool $writing, bool $editing): string {

		$h = '<div>'.\util\DateUi::numeric($eAnnotation['createdAt'], \util\DateUi::DAY_MONTH).'</div>';

		$h .= '<div>';

			if($editing) {

				$h .= $this->getAuthor($eAnnotation);
				$h .= $this->getUpdateForm($eAnnotation, $open);

			} else {

				$h .= '<div class="util-text-clamp" onrender="BankAnnotation.clamp()">';
					$h .= $this->getAuthor($eAnnotation);
					$h .= \util\TextUi::multiline($eAnnotation['text']);
				$h .= '</div>';
				$h .= '<a class="bank-annotation-more hide" onclick="BankAnnotation.expand(this)">'.s("Lire la suite").'</a>';
				if($eAnnotation['updatedAt'] !== NULL) {
					$h .= ' <span class="util-annotation">'.s("modifiée le {value}", $this->getDateTime($eAnnotation['updatedAt'])).'</span>';
				}

			}

		$h .= '</div>';

		if($editable) {
			$h .= '<div>'.($writing ? '' : $this->getActions($eAnnotation, $open)).'</div>';
		}

		return $h;

	}

	/**
	 * La vignette et le nom, suivis du rôle quand l'auteur n'est pas administrateur : un
	 * administrateur écrit chez lui, et c'est la voix d'un autre rôle, celui d'un comptable surtout,
	 * que la ligne doit distinguer.
	 */
	private function getAuthor(Annotation $eAnnotation): string {

		$eAnnotation->expects(['eRole']);

		$h = \user\UserUi::getVignette($eAnnotation['createdBy'], '1.25rem').' ';
		$h .= '<b>'.\user\UserUi::name($eAnnotation['createdBy']).'</b> ';

		if(
			$eAnnotation['eRole']->notEmpty() and
			$eAnnotation['eRole']['admin'] === FALSE
		) {
			$h .= '<span class="badge badge-outline">'.encode($eAnnotation['eRole']['name']).'</span> ';
		}

		return $h;

	}

	/**
	 * Le disque « Annoter » de la page d'une opération bancaire. Il ne dépend ni de l'état de l'opération ni d'une
	 * écriture figée (R3) : `CashflowUi::getGestures()` le pose avant de se demander si le reste est permis.
	 * Les réponses des annotations le remettent à sa place par son id (`annotation.v.php`).
	 */
	public function getAction(Cashflow $eCashflow, bool $open = FALSE): string {

		return \main\DesignUi::getDiscLink(s("Annoter"), 'chat-left-text', self::getActionAttributes($eCashflow, $open));

	}

	/**
	 * Le geste « Annoter » : il porte l'état ouvert de la ligne comme les autres liens, et chaque réponse le
	 * reconduit, sauf celle de « Annoter » : son « Annuler » rend la ligne telle qu'elle était avant (décision
	 * du 2026-09-27), et le champ ouvert n'y change rien.
	 *
	 * @return array<string, string>
	 */
	public static function getActionAttributes(Cashflow $eCashflow, bool $open = FALSE): array {

		return [
			'id' => 'bank-annotation-action-'.$eCashflow['id'],
			'data-ajax' => \structure\StructureUi::urlConnected('/bank/annotation:create').'&cashflow='.$eCashflow['id'].($open ? '&open=1' : ''),
			'data-ajax-method' => 'get',
		];

	}

	private function getActions(Annotation $eAnnotation, bool $open): string {

		$update = $eAnnotation->assertUpdate();
		$delete = $eAnnotation->assertDelete();

		$h = '';

		if($update) {
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/annotation:update').'&id='.$eAnnotation['id'].($open ? '&open=1' : '').'" data-ajax-method="get" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('pencil-fill').'</a>';
		}

		if($update and $delete) {
			$h .= '&nbsp;&nbsp;';
		}

		if($delete) {
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/annotation:doDelete').'" post-id="'.$eAnnotation['id'].'"'.($open ? ' post-open="1"' : '').' class="btn btn-only-icon btn-sm btn-outline-primary" data-confirm="'.s("Supprimer cette annotation ?").'">'.\Asset::icon('trash').'</a>';
		}

		return $h;

	}

	private function getRowUrl(Cashflow $eCashflow, bool $open, bool $editable): string {
		return \structure\StructureUi::urlConnected('/bank/annotation:row').'&cashflow='.$eCashflow['id'].($open ? '&open=1' : '').($editable ? '' : '&readonly=1');
	}

	/**
	 * Le lien qui referme un champ sans rien écrire, et que `BankAnnotation.closeOthers()` clique
	 * quand un autre champ s'ouvre ailleurs.
	 */
	private function getCancel(Cashflow $eCashflow, bool $open): string {
		return '<a data-ajax="'.$this->getRowUrl($eCashflow, $open, TRUE).'" data-ajax-method="get" class="btn btn-sm btn-outline-primary bank-annotation-cancel">'.s("Annuler").'</a>';
	}

	private function getUpdateForm(Annotation $eAnnotation, bool $open): string {

		// Le champ prend la place du texte, sous le nom de l'auteur : une colonne de libellé le
		// décalerait sans rien y mettre.
		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/bank/annotation:doUpdate'));

			$h .= $form->hidden('id', $eAnnotation);
			$h .= $form->hidden('open', $open);

			$h .= $form->group(
				content: $form->dynamicField($eAnnotation, 'text', function(\PropertyDescriber $d) {
					$d->attributes['onrender'] = 'this.focus(); this.setSelectionRange(this.value.length, this.value.length);';
				}),
				attributes: ['data-wrapper' => 'text', 'class' => 'mt-1']
			);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"), ['class' => 'btn btn-sm btn-primary']).' '.$this->getCancel($eAnnotation['cashflow'], $open)
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le même champ que la modification : le nom du membre, à la place du texte, dit déjà ce qui
	 * s'écrit. « Annoter » a ouvert la ligne, que l'ajout laisse ouverte ; son annulation la rend dans
	 * l'état qu'elle avait avant, que `open` porte.
	 */
	private function getCreateForm(Annotation $eAnnotation): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/bank/annotation:doCreate'));

			$h .= $form->hidden('cashflow', $eAnnotation['cashflow']);
			$h .= $form->hidden('open', TRUE);

			$h .= $form->group(
				content: $form->dynamicField($eAnnotation, 'text', function(\PropertyDescriber $d) {
					$d->attributes['onrender'] = 'this.focus();';
				}),
				attributes: ['data-wrapper' => 'text', 'class' => 'mt-1']
			);

			$h .= $form->group(
				content: $form->submit(s("Ajouter l'annotation"), ['class' => 'btn btn-sm btn-primary']).' '.$this->getCancel($eAnnotation['cashflow'], $eAnnotation['open'])
			);

		$h .= $form->close();

		return $h;

	}

	private function getDateTime(string $datetime): string {

		return s("{date} à {time}", [
			'date' => \util\DateUi::numeric($datetime, \util\DateUi::DAY_MONTH),
			'time' => \util\DateUi::numeric($datetime, \util\DateUi::TIME_HOUR_MINUTE),
		]);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Annotation::model()->describer($property, [
			'text' => s("Annotation"),
		]);

		switch($property) {

			case 'text' :
				$d->field = 'textarea';
				$d->attributes = [
					'rows' => 3,
					'data-limit' => Annotation::model()->getPropertyRange('text')[1],
				];
				break;

		}

		return $d;

	}

}
?>
