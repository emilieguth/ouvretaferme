<?php
namespace cash;

/**
 * Chaque source d'opération de caisse, dans les deux sens, a son libellé (CashUi::getText()).
 *
 * L'export CSV du cahier écrit ce libellé sur chaque ligne validée, et le match sans défaut lève sur une
 * source oubliée : une seule opération de cette source suffit à refuser l'export de toute l'année. La
 * source des factures électroniques (Cash::INVOICING) est restée sans libellé de son ajout à l'export du
 * cahier d'une structure qui en avait réglé une en espèces (22/10/2026).
 *
 * Les sources se lisent dans le modèle et non dans ce fichier, pour qu'une source ajoutée au schéma fasse
 * rougir ce test tant qu'elle n'a pas son libellé.
 *
 * Aucune base : le libellé ne dépend que de la source et du sens.
 *
 * Lancement : dev/test package=cash file=CashTextSource
 */
class CashTextSourceTest extends \Test {

	public function testEverySourceHasAText(): void {

		foreach(Cash::model()->getPropertyEnum('source') as $source) {

			foreach([Cash::CREDIT, Cash::DEBIT] as $type) {
				$this->assertTrue(CashUi::getText($source, $type) !== '', 'la source '.$source.' a un libellé en '.$type);
			}

		}

	}

}
