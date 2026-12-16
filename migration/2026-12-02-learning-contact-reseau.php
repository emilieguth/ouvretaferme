<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un réseau choisit si les e-mails de ses formations finissent par la phrase qui dit à qui écrire
	 * (`learning\DateEnrollmentUi::getContact()`) : `learningMailContact` de `structureCommunity`. La colonne
	 * s'ajoute vraie pour tous les réseaux, qui gardent ainsi la phrase qu'ils envoient déjà.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureCommunity', 'learningMailContact') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureCommunity', 'learningMailContact') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureCommunity ADD COLUMN learningMailContact TINYINT(1) NOT NULL DEFAULT 1 AFTER learningAdvanceWaiting, ALGORITHM=INSTANT');
			}

		}

	}

};
