<?php
namespace company;

/**
 * Le parcours de démarrage de la comptabilité, sur le composant d'onboarding du produit
 * (main/onboarding.css, navigation MainOnboarding) : trois étapes nommées sur le stepper,
 * chaque étape poste son propre formulaire et la page rechargée recalcule l'étape courante.
 *
 * Contrat : la planche « Votre structure, votre exercice, votre argent » validée le 01/09,
 * textes repris mot pour mot.
 */
class OnboardingUi {

	/**
	 * La page /comptabilite/decouvrir : l'accès au module de gestion, puis ce qu'il ouvre.
	 * $software est l'offre de la structure au jour présent : la page ne s'ouvre qu'à partir de l'offre Gestion
	 * (StructureLib::validateSoftware() dans public.p.php), une structure sans offre recevant la page fermée de l'abonnement.
	 * Sans le package des abonnements, aucune offre n'est nommée et le titre dit l'accès seul.
	 * $trialEnd est le dernier jour de l'essai en cours, NULL hors essai : la structure en essai n'a pas d'abonnement.
	 */
	public function getDiscover(\structure\Structure $eStructure, ?string $software, ?string $trialEnd = NULL): string {

		$buttons = '';

		if(CompanySetting::isAccountingAvailable($eStructure) === FALSE) {

			$title = $this->getNotInstalled($eStructure->producerType());

		} else {

			$offer = ($software === NULL) ? NULL : first(\structure\StructureUi::getObserverEntries('getOfferUrlEntries', $eStructure, $software))['name'];

			if($offer === NULL) {
				$title = s("Votre structure a accès aux fonctionnalités du module de gestion.");
			} else if($trialEnd !== NULL) {
				$title = s("Vous essayez actuellement les fonctionnalités de l'offre {offer} gratuitement jusqu'au {date}", ['offer' => $offer, 'date' => \util\DateUi::numeric($trialEnd, \util\DateUi::DATE)]);
			} else {
				$title = s("Votre abonnement à l'offre {offer} vous ouvre l'accès aux fonctionnalités du module de gestion !", ['offer' => $offer]);
			}

			$buttons = '<a data-ajax="/company/public:doInitialize" post-structure="'.$eStructure['id'].'" class="btn btn-primary btn-lg" data-waiter="'.s("Activation en cours...").'">'.s("Activer le module de gestion").'</a>';

		}

		// « Pas trop gros car ils peuvent utiliser les journaux de caisse et la banque »
		// (décision du 2026-09-02, qui a écarté le lot hors-france) : sur la vitrine une
		// annotation discrète sous le titre qu'elle précise, et seulement quand la structure a
		// DÉCLARÉ un pays hors France ; un pays vide n'affiche rien. L'étape 1 du parcours porte
		// le même message en évidence.
		if($eStructure['legalCountry']->notEmpty() and $eStructure->isFrance() === FALSE) {
			$text = '<p class="util-annotation">'.s("Le logiciel de comptabilité est conçu pour les entreprises françaises.").'</p>';
		} else {
			$text = '';
		}

		return \main\DesignUi::getStartPoster(title: $title, content: $text, buttons: $buttons).$this->getDiscoverFeatures($eStructure);

	}

	/**
	 * La page /comptabilite/demarrer, atteinte juste après l'activation du module de gestion.
	 *
	 * Elle rend son choix à l'utilisateur : le module ouvre plusieurs écrans, et l'activation en
	 * lançait un seul, le paramétrage de la comptabilité, que beaucoup ne cherchaient pas
	 * (retour du 2026-09-18 : « en l'occurrence sur [ma structure] je voulais aller directement à
	 * la banque »). Même forme que l'accueil qui suit la création d'une structure
	 * (\structure\StructureUi::getStarted()) : un welcome, puis une destination par carte.
	 *
	 * $closingTrial dit que l'essai en cours ferme la clôture de l'exercice (Subscription::TRIAL_CLOSED) : la structure
	 * l'apprend ici, et non à la dernière étape de sa première clôture.
	 */
	public function getStart(\structure\Structure $eStructure, string $origin, bool $closingTrial = FALSE): string {

		// `origin` vient de l'URL : une valeur inconnue rend le titre ordinaire, elle ne lève pas
		if($origin === 'reset') {
			$title = s("La comptabilité de {value} est réinitialisée", encode($eStructure['name']));
		} else {
			$title = s("Le module de gestion est activé !");
		}

		$text = '<p>'.s("Choisissez par quoi vous voulez démarrer.").'</p>';

		if($closingTrial) {
			$text .= '<p class="util-annotation">'.s("La clôture de l'exercice n'est pas comprise dans votre essai. Souscrivez à l'offre {offer} pour accéder à cette fonctionnalité.", ['offer' => encode(first(\structure\StructureUi::getObserverEntries('getFeatureOfferLinks', $eStructure, \structure\Structure::FEATURE_CLOSING))['name'])]).'</p>';
		}

		$h = \main\DesignUi::getWelcome(
			$title,
			$text,
			\Asset::svg('main', 'friends/poule.svg')
		);

		$h .= '<div class="util-cards util-cards-2">';

			foreach($this->getStartFeatures($eStructure) as $feature) {

				// Une entrée peut ne pas s'adresser à cette structure : `display` le dit, et son
				// absence vaut « toujours ».
				if(($feature['display'] ?? TRUE) === FALSE) {
					continue;
				}

				$h .= \main\DesignUi::getDeckEntry($feature['url'], $feature['icon'], $feature['domain'], $feature['title'], $feature['text']);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les destinations du module, dans l'ordre où la navigation de gauche les présente :
	 * l'écran ne demande aucun apprentissage de plus que le menu.
	 */
	private function getStartFeatures(\structure\Structure $eStructure): array {

		return [
			[
				// Une icône et non le logo de la réforme : réduit à la taille d'une pastille,
				// il n'est plus lisible et ne se reconnaît pas.
				'icon' => 'file-earmark-text',
				'domain' => 'commercialisation',
				'title' => s("Passez à la facturation électronique"),
				'text' => s("Recevez les factures de vos fournisseurs, envoyez les vôtres, gérez votre e-reporting."),
				'url' => \structure\StructureUi::urlInvoicingOnboarding($eStructure),
				// Même condition que l'onglet du menu : la réforme ne concerne que les
				// structures françaises.
				'display' => CompanySetting::isInvoicingActive($eStructure),
			],
			[
				'icon' => 'paperclip',
				'domain' => 'accounting',
				'title' => s("Déposez vos justificatifs"),
				'text' => s("Rassemblez vos factures et vos tickets d'achat, et rapprochez chacun de l'opération qu'il justifie."),
				'url' => \structure\StructureUi::urlProofs($eStructure),
				'display' => $eStructure->canProof(),
			],
			[
				'icon' => 'bank',
				'domain' => 'accounting',
				'title' => s("Suivez votre compte bancaire"),
				'text' => s("Connectez votre banque ou importez vos relevés, et rapprochez vos factures de vos opérations pour vérifier qui a payé."),
				'url' => \structure\StructureUi::urlBankOperations($eStructure),
			],
			[
				'icon' => 'journal-text',
				'domain' => 'accounting',
				'title' => s("Tenez vos cahiers de caisse"),
				'text' => s("Tracez vos entrées et sorties d'espèces comme la réglementation fiscale l'exige, et importez-les ensuite dans votre comptabilité."),
				'url' => \structure\StructureUi::urlCash(eStructure: $eStructure),
			],
			[
				'icon' => 'file-spreadsheet',
				'domain' => 'accounting',
				'title' => s("Préparez votre comptabilité"),
				'text' => s("Attribuez un numéro de compte à vos produits, puis exportez vos ventes et vos achats au format FEC pour votre logiciel comptable."),
				'url' => \structure\StructureUi::urlConnected('/preaccounting/', $eStructure),
			],
			[
				'icon' => 'journal-bookmark',
				'domain' => 'accounting',
				'title' => s("Démarrez la comptabilité"),
				'text' => s("Livre des recettes ou comptabilité complète ? Paramétrez votre comptabilité en 3 étapes."),
				'url' => '/comptabilite/parametrer?structure='.$eStructure['id'],
			],
		];

	}

	// Une phrase par catégorie refusée, sur le modèle du refus d'envoi des documents (structure\AlertUi,
	// Structure::notInstalled). La ferme de formation n'arrive jamais ici, CompanySetting::isAccountingAvailable()
	// la laissant activer le module : sans bras, une régression de cette garde lève au lieu d'afficher un refus.
	public function getNotInstalled(string $producerType): string {

		return match($producerType) {
			\structure\Structure::TEST => s("Une ferme de test ne peut pas activer le module de gestion."),
			\structure\Structure::LEARNER => s("Une ferme d'étudiant ne peut pas activer le module de gestion."),
			\structure\Structure::INSTALLATION => s("Un projet d'installation ne peut pas activer le module de gestion."),
			\structure\Structure::PROJECT => s("Une ferme projet d'un groupe ne peut pas activer le module de gestion."),
			\structure\Structure::SCHOOL => s("Une ferme école ne peut pas activer le module de gestion."),
		};

	}

	protected function getDiscoverFeatures(\structure\Structure $eStructure): string {

		$h = '';

		// Textes d'origine de la page historique (getAccounting() de Home.u.php, supprimée par ce
		// lot), repris par l'amendement du 2026-09-01 : « ferme » → « structure ». Les
		// trois accroches exclamatives (highlight) reviennent par son 4e amendement du même jour,
		// ton assumé en décision produit ; la faute d'origine « bancaire » y est corrigée.
		$features = [
			[
				'icon' => \Asset::icon('bank'),
				'domain' => 'accounting',
				'title' => s("Banque"),
				'text' => s("Connectez votre compte bancaire pour des imports automatiques de vos relevés bancaires et faites un rapprochement automatique avec vos factures pour vérifier en trois clics qui a payé."),
				'highlight' => s("Terminée la vérification des relevés bancaires ligne par ligne !"),
			],
			[
				'icon' => \Asset::icon('paperclip'),
				'domain' => 'accounting',
				'title' => s("Justificatifs"),
				'text' => s("Déposez vos factures et vos tickets d'achat, en PDF ou en photo depuis votre téléphone. {siteName} lit chaque justificatif et vous propose l'opération bancaire ou l'opération de caisse qui lui correspond, il ne vous reste qu'à confirmer."),
				// acceptProof() et non canProof() comme l'accueil du module : la structure qui le découvre ne l'a pas encore.
				// acceptRealService() et acceptRealAccounting() parce que le texte promet la lecture, que ReadLib refuse à une
				// structure de formation (R-62) et à une structure de test du bac à sable
				'display' => ($eStructure->acceptProof() and $eStructure->acceptRealService() and $eStructure->acceptRealAccounting()),
			],
			[
				'icon' => \Asset::icon('journal-text'),
				'domain' => 'accounting',
				'title' => s("Cahiers de caisse"),
				'text' => s("{siteName} vous permet de tenir vos cahiers de caisse en ligne pour gérer les encaissements liés à votre activité et être en règle vis-à-vis de l'administration fiscale."),
				'highlight' => s("Un cahier de caisse peut être importé en un clic dans votre comptabilité !"),
			],
			[
				'icon' => \Asset::icon('journal-bookmark'),
				'domain' => 'accounting',
				'title' => s("Comptabilité complète, même au micro-BA"),
				'text' => s("Vous êtes en comptabilité de trésorerie, savez tenir la comptabilité de votre structure et connaissez vos écritures comptables et classes de compte ? Utilisez {siteName} comme logiciel comptable."),
			],
			[
				'icon' => \Asset::icon('journal-bookmark'),
				'domain' => 'accounting',
				'title' => s("Livre des recettes"),
				'text' => s("Même sans comptabilité complète, vous pouvez tenir le livre des recettes de votre structure sur {siteName}. Le livre des recettes est une obligation légale pour votre activité si vous êtes au micro-BA."),
			],
			[
				'icon' => \Asset::icon('file-spreadsheet'),
				'domain' => 'settings',
				'title' => s("Précomptabilité"),
				'text' => s("Exportez les données de vos ventes et exportez vos factures au format FEC pour les importer sur votre logiciel de comptabilité."),
				'highlight' => s("Faire la comptabilité de ses ventes devient un jeu d'enfant !"),
			],
		];

		$h .= '<div class="util-cards util-cards-2">';

		foreach($features as $feature) {

			if(($feature['display'] ?? TRUE) === FALSE) {
				continue;
			}

			$h .= '<div class="util-deck util-deck-lg">';

				$h .= \main\DesignUi::getDeckHeadVisual(
					'<div class="util-icon util-icon-round util-icon-'.$feature['domain'].'">'.$feature['icon'].'</div>',
					$feature['title'],
					[$feature['text'], isset($feature['highlight']) ? '<b>'.$feature['highlight'].'</b>' : '']
				);

				if(isset($feature['button'])) {
					$h .= '<div class="util-deck-band util-deck-band-doors">'.$feature['button'].'</div>';
				}

			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	public function getOnboarding(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $step, ?bool $hasVat, ?string $vatNumber, string $bankAccountClass, string $cashAccountClass, \company\AccountingHelp $eAccountingHelp): string {

		// Posés ici et non au constructeur : getDiscover() n'a besoin d'aucun de ces assets, et
		// une feuille chargée s'accumule en navigation ajax bien au-delà de son écran.
		\Asset::css('main', 'onboarding.css');
		\Asset::js('main', 'onboarding.js');
		\Asset::css('company', 'onboarding.css');
		\Asset::js('company', 'onboarding.js');

		$h = '<div id="company-onboarding" class="onboarding" data-step="'.$step.'" onrender="CompanyOnboarding.start(this)">';

			$h .= '<div class="onboarding-header">';
				$h .= '<p class="onboarding-header-text">'.s("Livre des recettes ou comptabilité complète ? Paramétrez votre comptabilité en 3 étapes.").'</p>';
			$h .= '</div>';

			$h .= '<div class="util-card onboarding-panel">';

				$h .= '<div class="onboarding-steps">';
					$h .= $this->getProgress($step, $eFinancialYear);
					$h .= $this->getStepStructure($eStructure, $hasVat, $vatNumber);
					$h .= $this->getStepFinancialYear($eStructure, $eFinancialYear);
					$h .= $this->getStepMoney($eStructure, $eFinancialYear, $eAccountingHelp);
				$h .= '</div>';

				$h .= $this->getPreview($eStructure, $eFinancialYear, $step, $hasVat, $bankAccountClass, $cashAccountClass);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getProgress(int $step, \financialYear\FinancialYear $eFinancialYear): string {

		// L'étape 3 ne se limite plus à l'argent depuis qu'elle accueille la reprise d'historique ;
		// l'aperçu de droite garde « Votre argent », qui ne montre que les comptes.
		$names = [
			1 => s("Votre structure"),
			2 => $eFinancialYear->isCashReceipts() ? s("Votre année") : s("Votre exercice"),
			3 => s("Démarrer"),
		];

		$h = '<div class="onboarding-progress">';

			$h .= '<div class="onboarding-stepper">';
			foreach(array_keys($names) as $s) {
				$h .= '<span data-step="'.$s.'"'.($s <= $step ? ' class="is-done"' : '').'></span>';
			}
			$h .= '</div>';

			// ⚠️ `data-onboarding-name` porte le numéro de l'étape : le délégué de `onboarding.js`
			// s'en sert pour y mener au clic. Sans lui, la barre nomme trois étapes sans en laisser
			// atteindre aucune, ce qui ressemble à une navigation sans en être une.
			$h .= '<div class="onboarding-progress-label onboarding-progress-names">';
			foreach($names as $s => $name) {
				$h .= '<span data-onboarding-name="'.$s.'">'.($s === $step ? '<b>'.$name.'</b>' : $name).'</span>';
			}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Écran 1 · Votre structure. Deux blocs dans la même section, un seul visible : le
	 * formulaire pré-rempli (cas courant), et la demande de SIRET (structure jamais renseignée,
	 * l'annuaire remplit le reste). Le SIRET est obligatoire pour une structure française —
	 * la variante « non enregistrée » a été retirée le 2026-09-01, et le SIREN
	 * remplacé par le SIRET (« SIRET uniquement ») le même jour au soir : l'établissement est
	 * exact, le cas multi-établissements disparaît du parcours.
	 */
	protected function getStepStructure(\structure\Structure $eStructure, ?bool $hasVat, ?string $vatNumber): string {

		// Là où l'identité légale est fermée (`StructureSetting::$legalOpen`), l'annuaire n'est pas interrogé : elle se lit.
		$askSiret = (\structure\StructureSetting::$legalOpen and $eStructure->isFrance() and $eStructure['siret'] === NULL);

		$h = '<section class="onboarding-step" data-step="1">';

			// L'avertissement ne vaut que pour une structure qui a déclaré un pays étranger (décidé le
			// 2026-09-02). Un pays vide ne dit pas que la structure est à l'étranger, et n'affiche rien.
			if($eStructure['legalCountry']->notEmpty() and $eStructure->isFrance() === FALSE) {
				$h .= '<div class="util-block-info">'.s("Le logiciel de comptabilité est conçu pour les entreprises françaises.").'</div>';
			}

			$h .= $this->getBlockSiret($eStructure, visible: $askSiret);
			$h .= $this->getBlockKnown($eStructure, $hasVat, $vatNumber, visible: $askSiret === FALSE);
		$h .= '</section>';

		return $h;

	}

	// Le groupage lisible d'un SIRET : les 9 chiffres du SIREN par trois, puis le NIC, jamais
	// un chunk uniforme qui couperait 3-3-3-3-2.
	protected function formatSiret(string $siret): string {

		return trim(chunk_split(substr($siret, 0, 9), 3, ' ')).' '.substr($siret, 9);

	}

	protected function getBlockKnown(\structure\Structure $eStructure, ?bool $hasVat, ?string $vatNumber, bool $visible): string {

		$form = new \util\FormUi();

		$siret = $eStructure['siret'];
		$isFrance = $eStructure->isFrance();

		// L'adresse est demandée quand personne d'autre ne peut la fournir : hors France (pas
		// d'annuaire, la validation du module l'exige quand même), ou en France quand l'annuaire
		// la masque (fiche non diffusible, R11) — les wrappers se dévoilent alors côté serveur
		// quand la valeur manque sur une structure résolue, et côté client par fillKnown().
		$groupAddress = '<div data-onboarding-address class="'.(($isFrance === FALSE or ($siret !== NULL and in_array($eStructure['legalStreet1'], [NULL, ''], TRUE))) ? '' : 'hide').'">';
			$groupAddress .= $form->group(
				s("Adresse"),
				$form->text('legalStreet1', $eStructure['legalStreet1'])
			);
		$groupAddress .= '</div>';

		$groupPostcode = '<div data-onboarding-postcode class="'.(($isFrance === FALSE or ($siret !== NULL and $eStructure['legalPostcode'] === NULL)) ? '' : 'hide').'">';
			$groupPostcode .= $form->group(
				s("Code postal"),
				$form->text('legalPostcode', $eStructure['legalPostcode'])
			);
		$groupPostcode .= '</div>';

		$h = '<div data-onboarding-block="known" class="'.($visible ? '' : 'hide').'">';

			$h .= $form->openAjax('/company/public:doOnboardingStructure', ['autocomplete' => 'off']);

				$h .= $form->hidden('structure', $eStructure['id']);

				$h .= '<h2>'.s("Voici ce que nous savons de votre structure").'</h2>';

				// L'annuaire des entreprises est français : le citer à une structure qui s'est
				// déclarée ailleurs serait faux, elle a tout saisi à la main. Un pays vide ne dit
				// rien, la mention reste.
				if(
					\structure\StructureSetting::$legalOpen === FALSE or
					($eStructure['legalCountry']->notEmpty() and $isFrance === FALSE)
				) {
					$h .= '<p class="onboarding-help">'.s("Tout vient de ce que vous avez déjà renseigné.").'</p>';
				} else {
					$h .= '<p class="onboarding-help">'.s("Tout vient de ce que vous avez déjà renseigné et de l'annuaire des entreprises.").'</p>';
				}

				$h .= '<div>';

					if(\structure\StructureSetting::$legalOpen === FALSE) {

						// L'identité ne se règle pas ici : elle se lit, et l'enregistrement reprend celle de la
						// structure (`OnboardingLib`). Les champs cachés tiennent l'aperçu, qui les lit.
						$h .= \structure\StructureUi::getLegalIdentityReadOnly($form, $eStructure);
						$h .= $form->hidden('legalName', $eStructure['legalName']);
						$h .= $form->hidden('siret', $siret ? $this->formatSiret($siret) : '');
						$h .= $form->hidden('legalCity', $eStructure['legalCity']);

					} else {

						$h .= $form->group(
							s("Raison sociale"),
							$form->text('legalName', $eStructure['legalName'] ?? $eStructure['name'])
						);

						if($eStructure->isFrance()) {
							// Un SIRET corrigé à la main se re-résout dans la foulée : sans cela, les
							// champs postés décriraient l'ancien établissement et le SIRET le nouveau.
							$h .= $form->group(
								s("SIRET"),
								$form->text('siret', $siret ? $this->formatSiret($siret) : '', ['onchange' => 'CompanyOnboarding.refreshSiret(this)'])
							);
						}

						$h .= $form->group(
							s("Commune"),
							$form->text('legalCity', $eStructure['legalCity'])
						);

						$h .= $groupAddress.$groupPostcode;

					}

					$h .= $form->group(
						s("Forme juridique"),
						$form->select('legalCategory', \structure\StructureUi::getLegalCategories(), $eStructure['legalCategory'])
							.'<p class="util-annotation company-onboarding-annotation'.(($eStructure['legalCategory'] === NULL or $siret === NULL) ? ' hide' : '').'" data-onboarding-deduced>'.s("Déduite du SIRET.").'</p>'
					);

					$h .= $this->getGroupVat($form, $hasVat, $vatNumber);

				$h .= '</div>';

				$h .= '<div class="onboarding-footer">';
					$h .= '<div class="onboarding-footer-main">';
						$h .= $form->submit(s("C'est bien ça").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary']);
					$h .= '</div>';
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	protected function getBlockSiret(\structure\Structure $eStructure, bool $visible): string {

		$form = new \util\FormUi();

		$h = '<div data-onboarding-block="siret" class="'.($visible ? '' : 'hide').'">';

			$h .= '<h2>'.s("Quel est le numéro SIRET de votre structure ?").'</h2>';
			$h .= '<p class="onboarding-help">'.s("L'annuaire des entreprises remplit le reste : raison sociale, commune, forme juridique.").'</p>';

			// Un SIRET complet fait 14 chiffres : la recherche part d'elle-même quand ils y sont,
			// sans bouton à cliquer. Entrée reste un filet pour relancer une recherche qui a
			// échoué sans que le numéro change.
			$h .= $form->group(
				s("SIRET · 14 chiffres"),
				'<div class="company-onboarding-siren">'
					.$form->text('siretQuery', '', [
						'placeholder' => s("123 456 789 00012"),
						'oninput' => 'CompanyOnboarding.changeSiret(this)',
						'onkeydown' => 'if(event.key === \'Enter\') { CompanyOnboarding.querySiret(this); }',
					])
				.'</div>'
				.'<p class="util-annotation company-onboarding-annotation color-danger hide" data-onboarding-siret-error>'.s("Aucune structure n'a été trouvée pour ce SIRET.").'</p>'
			);

		$h .= '</div>';

		return $h;

	}

	protected function getGroupVat(\util\FormUi $form, ?bool $hasVat, ?string $vatNumber): string {

		// La date d'effet alimente l'historique de l'assujettissement (ConfigurationLib::update()),
		// comme le formulaire TVA du produit : début d'année civile, l'exercice n'existant pas encore.
		// La création du premier exercice la recule à son début s'il commence avant
		// (OnboardingLib::createHasVatHistoryForFirstFinancialYear()).
		// Pas de 'required' sur le select : il retire l'option vide et le navigateur présélectionne alors
		// « Redevable », une réponse que la structure n'a pas donnée. Le vide est refusé par
		// Configuration::hasVat.required.
		return $form->hidden('hasVatEffectiveAt', \Clock::year().'-01-01')
			.$form->group(
				s("TVA"),
				$form->select('hasVat', [
					1 => s("Redevable"),
					0 => s("Non redevable"),
				], match($hasVat) {
					TRUE => 1,
					FALSE => 0,
					NULL => NULL,
				})
			)
			.(\structure\StructureSetting::$legalOpen ? $form->group(
				s("Numéro de TVA intracommunautaire"),
				$form->text('vatNumber', $vatNumber, ['placeholder' => s("Ex. : {value}", 'FR01234567890')]),
				['data-wrapper' => 'vatNumber']
			) : '');

	}

	/**
	 * Le seuil du réel normal en chiffres, ou nommé sans chiffre quand le barème de l'année n'est pas publié (lot régime
	 * de la liasse fiscale).
	 */
	protected function getRealNormalDescription(\structure\Structure $eStructure): string {

		if($eStructure['realNormalReference'] === NULL) {
			return s("Recettes moyennes sur trois ans au-dessus du seuil du réel normal, ou option demandée aux impôts.");
		}

		$amount = \util\TextUi::money($eStructure['realNormalReference'], precision: 0);

		if($eStructure['legalCategory'] === \structure\StructureSetting::CATEGORIE_GAEC) {
			return s("Recettes moyennes au-delà de {amount} par associé exploitant sur trois ans, ou option demandée aux impôts.", ['amount' => $amount]);
		}

		return s("Recettes moyennes au-delà de {amount} sur trois ans, ou option demandée aux impôts.", ['amount' => $amount]);

	}

	/**
	 * Écran 2 · Votre exercice, la tenue d'abord (tranché le 31/08) : le régime n'apparaît qu'en
	 * comptabilité complète, au livre des recettes l'écran s'arrête à la première question.
	 * Aucun pré-coché sur la tenue ni le régime.
	 */
	protected function getStepFinancialYear(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$form = new \util\FormUi();

		$exists = $eFinancialYear->notEmpty();

		// Tenue, régime et type restent modifiables tant que l'exercice n'a aucune écriture, comme au
		// panneau de l'exercice (FinancialYearLib::getPropertiesUpdate()) ; les dates ne se reprennent pas
		// ici, elles se changent au panneau tant que FinancialYearLib::getDatesLock() ne rend rien
		$editable = ($exists === FALSE or $eFinancialYear['nOperation'] === 0);

		$modes = [
			\financialYear\FinancialYear::CASH_RECEIPTS => [
				'title' => s("Un livre des recettes"),
				'desc' => s("Seulement vos recettes et vos dépenses."),
			],
			\financialYear\FinancialYear::ACCOUNTING => [
				'title' => s("Une comptabilité complète"),
				'desc' => s("Recettes et dépenses, bilan, comptes."),
			],
		];

		// Les titres viennent du describer produit — forme longue partout dans le parcours
		// (« Réel simplifié agricole », arbitrage du 2026-09-02 qui a remplacé la forme
		// courte du 31/08) ; seules les descriptions appartiennent aux cartes.
		$titles = \financialYear\FinancialYearUi::p('taxSystem')->values;

		$taxSystems = [
			\financialYear\FinancialYear::MICRO_BA => [
				'title' => $titles[\financialYear\FinancialYear::MICRO_BA],
				'desc' => s("Recettes moyennes sous le seuil, imposition forfaitaire."),
			],
			\financialYear\FinancialYear::BA_REEL_SIMPLIFIE => [
				'title' => $titles[\financialYear\FinancialYear::BA_REEL_SIMPLIFIE],
				'desc' => s("Résultat réel et déclaration simplifiée, sous le seuil du réel normal."),
			],
			\financialYear\FinancialYear::BA_REEL_NORMAL => [
				'title' => $titles[\financialYear\FinancialYear::BA_REEL_NORMAL],
				'desc' => $this->getRealNormalDescription($eStructure),
			],
			\financialYear\FinancialYear::MICRO_ENTREPRISE => [
				'title' => $titles[\financialYear\FinancialYear::MICRO_ENTREPRISE],
				'desc' => s("Pour une activité non agricole, imposition forfaitaire sur les recettes."),
			],
		];

		$callbackTile = fn(array $tiles) => fn(string $value) => \main\DesignUi::getOnboardingTile($tiles[$value]['title'], $tiles[$value]['desc']);

		$mode = $exists ? $eFinancialYear['accountingMode'] : NULL;
		$isCashReceipts = ($mode === \financialYear\FinancialYear::CASH_RECEIPTS);
		$isAccounting = ($mode === \financialYear\FinancialYear::ACCOUNTING);

		$h = '<section class="onboarding-step" data-step="2">';

			$h .= $form->openAjax($exists ? '/company/public:doOnboardingFinancialYear' : '/company/public:doCreate', ['autocomplete' => 'off']);

				$h .= $form->hidden('structure', $eStructure['id']);

				$h .= '<h2>'.s("Que devez-vous tenir ?").'</h2>';

				// L'aide contredirait les champs figés d'un exercice qui porte des écritures (R1).
				if($editable) {
					$h .= '<p class="onboarding-help">'.s("Votre choix reste modifiable tant que vous n'avez rien écrit.").'</p>';
				}

				$h .= $form->group(
					content: '<div class="onboarding-tiles">'.$form->radios('accountingMode', array_combine(array_keys($modes), array_keys($modes)), $mode, [
						'required' => TRUE,
						'callbackRadioContent' => $callbackTile($modes),
						'callbackRadioAttributes' => fn() => ['onclick' => 'CompanyOnboarding.changeMode(this)'] + ($editable ? [] : ['disabled' => 'disabled']),
					]).'</div>',
					attributes: ['data-wrapper' => 'accountingMode'],
					nested: TRUE
				);

				$h .= \main\DesignUi::getCallout('info', s("Votre livre suit l'année civile, il n'y a rien d'autre à régler."), $isCashReceipts ? '' : 'hide', ['data-onboarding-cash-receipts']);

				$h .= '<div data-onboarding-accounting class="company-onboarding-details'.($isAccounting ? '' : ' hide').'">';

					$h .= '<h2 class="company-onboarding-subtitle">'.s("Votre régime fiscal").'</h2>';

					$h .= '<div class="onboarding-tiles">'.$form->radios('taxSystem', array_combine(array_keys($taxSystems), array_keys($taxSystems)), $exists ? $eFinancialYear['taxSystem'] : NULL, [
						'required' => TRUE,
						'callbackRadioContent' => $callbackTile($taxSystems),
						'callbackRadioAttributes' => fn() => ['onclick' => 'CompanyOnboarding.changeTaxSystem(this)'] + (($editable === FALSE or $isAccounting === FALSE) ? ['disabled' => 'disabled'] : []),
					]).'</div>';

					// Le marqueur garde les dates figées quand le choix de la tenue rouvre le bloc (CompanyOnboarding.toggleBlock())
					if($exists) {
						$attributesDate = ['disabled' => 'disabled', 'data-onboarding-frozen' => ''];
					} else if($isAccounting === FALSE) {
						$attributesDate = ['disabled' => 'disabled'];
					} else {
						$attributesDate = [];
					}

					$h .= '<div>';
						$h .= $form->group(
							s("Date de début"),
							$form->date('startDate', $exists ? $eFinancialYear['startDate'] : \Clock::year().'-01-01', $attributesDate)
						);
						$h .= $form->group(
							s("Date de fin"),
							$form->date('endDate', $exists ? $eFinancialYear['endDate'] : \Clock::year().'-12-31', $attributesDate)
						);
					$h .= '</div>';

					$h .= '<p class="util-annotation hide" data-onboarding-forced-mode>'.s("Tenue : {mode} · imposée par votre régime", ['mode' => '<b>'.s("comptabilité complète").'</b>']).'</p>';

					$h .= $form->group(
						s("Type de comptabilité"),
						$form->select('accountingType', [
							\financialYear\FinancialYear::CASH => s("Trésorerie"),
							\financialYear\FinancialYear::ACCRUAL => s("Engagement (bêta)"),
						], $exists ? $eFinancialYear['accountingType'] : \financialYear\FinancialYear::CASH, ['required' => TRUE, ...(($editable === FALSE or $isAccounting === FALSE or ($exists and $eFinancialYear->isAccrualRequired())) ? ['disabled' => 'disabled'] : [])])
						.'<p class="util-annotation company-onboarding-annotation'.(($exists and $eFinancialYear->isAccrualRequired()) ? ' hide' : '').'" data-onboarding-type-deduced>'.s("Déduit de votre régime.").'</p>'
						.'<p class="util-annotation company-onboarding-annotation'.(($exists and $eFinancialYear->isAccrualRequired()) ? '' : ' hide').'" data-onboarding-type-forced>'.s("Imposé par votre régime.").'</p>'
					);

				$h .= '</div>';

				// Pas de « Retour » : on recule en cliquant le nom d'une étape dans la barre, qui
				// donne les trois destinations au lieu d'un seul cran sans nom.
				$h .= '<div class="onboarding-footer'.(($exists === FALSE and $mode === NULL) ? ' hide' : '').'" data-onboarding-footer>';
					$h .= '<div class="onboarding-footer-main">';
					if($editable === FALSE) {
						$h .= '<a class="btn btn-primary" data-onboarding-next>'.s("Continuer").' '.\Asset::icon('arrow-right').'</a>';
					} else {
						$h .= $form->submit(s("Continuer").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary'.($isCashReceipts ? '' : ' hide'), 'data-onboarding-submit-cash-receipts' => '']);
						$h .= $form->submit(($exists ? s("Continuer") : s("Créer mon exercice")).' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary'.($isCashReceipts ? ' hide' : ''), 'data-onboarding-submit-accounting' => '']);
					}
					$h .= '</div>';
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</section>';

		return $h;

	}

	/**
	 * Écran 3 · Par quoi voulez-vous commencer ? Chaque tuile porte son geste, aucun bouton global
	 * (retenu le 01/09). Les gestes bancaires ouvrent les panneaux existants,
	 * le geste caisse crée le cahier sans formulaire.
	 */
	protected function getStepMoney(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \company\AccountingHelp $eAccountingHelp): string {

		$h = '<section class="onboarding-step" data-step="3">';

			$h .= '<h2>'.s("Par quoi voulez-vous commencer ?").'</h2>';
			$h .= '<p class="onboarding-help">'.s("Vous pourrez ajouter les autres à tout moment depuis le menu.").'</p>';

			$h .= '<div class="util-card">';
				$h .= '<div class="util-card-title">'.s("Un compte bancaire").'</div>';
				$h .= '<p class="util-card-info">'.s("Aucun numéro à saisir : la connexion ou le relevé suffisent.").'</p>';
				$h .= '<div class="util-card-buttons">';
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'&origin=connect" class="btn btn-sm btn-primary">'.s("Connecter ma banque").'</a>';
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'&origin=ofx" class="btn btn-sm btn-outline-primary">'.($eFinancialYear->isCashReceipts() ? s("Déposer un relevé de banque (OFX)") : s("Déposer un relevé (OFX)")).'</a>';
				$h .= '</div>';
			$h .= '</div>';

			// Une structure qui a désactivé les espèces dans ses moyens de règlement ne se voit pas
			// proposer d'ouvrir un cahier dessus : le geste ne laisse aucun choix de moyen, il n'a
			// donc rien à offrir ici et la création serait refusée.
			if($eStructure['acceptCashRegister']) {

				$h .= '<div class="util-card">';
					$h .= '<div class="util-card-title">'.s("Des encaissements en espèces").'</div>';
					$h .= '<p class="util-card-info">'.s("Utilisez un cahier de caisse par moyen de paiement pour noter vos recettes et vos dépenses.").'</p>';
					$h .= '<div class="util-card-buttons">';
						$h .= '<a data-ajax="/company/public:doOnboardingRegister?structure='.$eStructure['id'].'" class="btn btn-sm btn-primary">'.s("Ouvrir mon cahier de caisse").'</a>';
					$h .= '</div>';
				$h .= '</div>';

			}

			$h .= $this->getStepMoneyHistory($eStructure, $eFinancialYear, $eAccountingHelp);

			$h .= '<div class="onboarding-footer">';
				$h .= '<div class="onboarding-footer-main">';
				// Un simple lien (R13 v2, « on ne force pas le retour depuis le livre journal »,
				// décidé le 2026-09-02) : le livre journal ne renvoie plus vers le parcours, la porte
				// n'a plus rien à mémoriser.
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal" class="onboarding-header-skip company-onboarding-underline">'.s("Écrire sans banque ni caisse").'</a>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</section>';

		return $h;

	}

	/**
	 * La reprise d'un historique n'est pas du même ordre que les deux gestes au-dessus : elle
	 * dépose une demande et attend une réponse humaine, et elle ne dispense d'aucun des deux.
	 * D'où le rang secondaire (direction C arbitrée le 03/09) porté par
	 * `util-block-optional`. Les marges propres des composants sont toutes annulées ici : c'est le
	 * `gap` de l'étape qui espace ses éléments, et une marge conservée s'y ajouterait.
	 *
	 * Le livre des recettes n'a pas d'historique à reprendre : la proposition ne s'y affiche pas.
	 */
	protected function getStepMoneyHistory(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \company\AccountingHelp $eAccountingHelp): string {

		if($eFinancialYear->empty() or $eFinancialYear['accountingMode'] !== \financialYear\FinancialYear::ACCOUNTING) {
			return '';
		}

		$url = \structure\StructureUi::urlBase($eStructure).'/company/accountingHelp?origin='.OnboardingLib::ORIGIN;

		// La feuille du navigateur centre un <hr> par margin-inline: auto, ce qui le réduit à 2 px
		// dans une colonne flex ; les marges latérales lui rendent la largeur de l'étape.
		$h = '<hr class="mt-0 mb-0 ml-0 mr-0" />';

		$h .= '<p class="util-block-title mb-0">';

		$h .= s("Vous reprenez une comptabilité existante ?");

			if($eStructure['hasAccountingHelp'] === FALSE) {
				$h .= '<span class="font-xs" style="display: block;">'.\Asset::icon('star-fill').' '.s("Fonctionnalité soumise à abonnement").'</span>';
			}

		$h .= '</p>';

		$h .= '<div class="util-block-optional mb-0">';

			if($eStructure->acceptRealService() === FALSE) {

				$h .= \structure\StructureUi::getRealServiceInfo(\company\AccountingHelpUi::getRealServiceRefusal());

			} else if($eAccountingHelp->notEmpty()) {

				[$title, $text] = \company\AccountingHelpUi::getPendingSummary($eAccountingHelp);

				$h .= '<h3>'.$title.'</h3>';
				$h .= '<p>'.$text.'</p>';
				$h .= '<a href="'.$url.'" class="btn btn-outline-primary">'.s("Voir ma demande").'</a>';

			} else {

				$h .= '<p>'.s("Déposez les documents remis par votre comptable : FEC, tableau d'immobilisations ou dossier complet. Nous nous chargeons de la reprise.").'</p>';
				$h .= '<a href="'.$url.'" class="btn btn-outline-primary">';
					if($eStructure['hasAccountingHelp'] === FALSE) {
						$h .= \Asset::icon('star-fill').' ';
					}
					$h .= s("Déposer mes documents");
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getPreview(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $step, ?bool $hasVat, string $bankAccountClass, string $cashAccountClass): string {

		$h = '<aside class="onboarding-preview">';

			$h .= '<div class="onboarding-preview-header">';
				$h .= '<span class="onboarding-preview-title">'.s("Votre comptabilité").'</span>';
			$h .= '</div>';

			$h .= '<div class="onboarding-preview-body">';
				$h .= $this->getPreviewStructure($eStructure, $step, $hasVat);
				$h .= $this->getPreviewFinancialYear($eFinancialYear, $step);
				$h .= $this->getPreviewMoney($eStructure, $eFinancialYear, $step, $bankAccountClass, $cashAccountClass);
			$h .= '</div>';

			// La poule de decouvrir accompagne le parcours (demande du 2026-09-01) :
			// posée dans le vide de la colonne, entre l'aperçu et le bloc info.
			$h .= '<div class="company-onboarding-mascot">'.\Asset::svg('main', 'friends/poule.svg').'</div>';

			$h .= '<div class="util-card onboarding-tip">';
				$h .= \Asset::icon('info-circle');
				$h .= '<div>';
					$h .= '<span data-onboarding-tip="1"'.($step === 1 ? ' class="is-current"' : '').'>'.s("Ces informations servent aux documents de fin d'exercice. Vous pourrez toujours les corriger depuis les réglages.").'</span>';

					// Le tip 2 décrit ce que la validation va créer : rien à dire quand
					// l'exercice existe (R1), et le texte suit la tuile cochée (R2) — deux spans
					// par tenue, cachés tant qu'aucune tuile n'est choisie, basculés par
					// changeMode(). Sans span visible, l'encadré entier disparaît (règle :has
					// d'onboarding.css).
					if($eFinancialYear->empty()) {
						$h .= '<span data-onboarding-tip="2" data-onboarding-tip-mode="accounting" class="hide'.($step === 2 ? ' is-current' : '').'">'.s("La validation crée l'exercice, met en place votre plan de comptes et vos journaux. Le plan agricole équipe 98 % des exercices.").'</span>';
						$h .= '<span data-onboarding-tip="2" data-onboarding-tip-mode="cash-receipts" class="hide'.($step === 2 ? ' is-current' : '').'">'.s("La validation crée l'année civile, avec son registre des achats et son livre des recettes.").'</span>';
					}

					// Au livre des recettes, aucun numéro de compte ne se demande ni ne se personnalise : le
					// tip 3 n'a rien à dire, et l'encadré disparaît seul à l'étape 3
					if($eFinancialYear->isCashReceipts() === FALSE) {
						$h .= '<span data-onboarding-tip="3"'.($step === 3 ? ' class="is-current"' : '').'>';
							$h .= s("Le premier compte bancaire prend le compte de banque du plan, le cahier de caisse son compte de caisse.").' ';
							$h .= s("Pour personnaliser les comptes de votre plan comptable, rendez-vous dans <link>Paramètres > Comptabilité > Le plan comptable</link>.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/account/', $eStructure).'">']);
						$h .= '</span>';
					}
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</aside>';

		return $h;

	}

	protected function getPreviewStructure(\structure\Structure $eStructure, int $step, ?bool $hasVat): string {

		$h = '<div class="preview-block">';
			// La puce dit « acquis » (tranché maquetteur du 2026-09-02) : à l'étape 1 rien n'est
			// validé, le nom vient du compte — la carte courante reste sans puce, comme l'argent
			// à l'étape 3.
			$h .= '<h4>'.($step > OnboardingLib::STEP_STRUCTURE ? '<span class="ok">●</span> ' : '').s("Votre structure").'</h4>';
			$h .= '<ul>';

			// Le même détail à toutes les étapes (R20, demandé le 2026-09-02 : « on devait pas avoir
			// une récap des infos saisies ? ») — la forme condensée des étapes 2-3 que portait la
			// planche est remplacée. Une ligne sans valeur ne s'affiche pas (R18), et la TVA n'est
			// une valeur qu'à partir de l'étape 2 : à l'étape 1 c'est le formulaire qui porte le
			// choix, le récapitulatif n'anticipe pas le défaut.
			//
			// Tant que l'étape 1 est ouverte, le formulaire de gauche peut encore changer ces
			// valeurs : les lignes y sont toutes rendues, masquées tant qu'elles sont vides, et
			// renderPreviewStructure() les met à jour à la frappe (R21, demandé le 2026-09-02 :
			// « mets à jour la ligne du récapitulatif en direct »). Une fois l'étape passée, la
			// valeur est acquise et une ligne vide ne se rend plus du tout.
			$isEditable = ($step === OnboardingLib::STEP_STRUCTURE);

			$line = function(string $property, string $label, ?string $value) use($isEditable): string {

				if($value === NULL and $isEditable === FALSE) {
					return '';
				}

				return '<li data-onboarding-preview="'.$property.'"'.($value === NULL ? ' class="hide"' : '').'>'
					.'<span>'.$label.'</span>'
					.'<span data-onboarding-preview-value>'.($value ?? '').'</span>'
				.'</li>';

			};

			$h .= $line('legalName', s("Raison sociale"), encode($eStructure['legalName'] ?? $eStructure['name']));

			if($eStructure->isFrance()) {
				$h .= $line('siret', s("SIRET"), ($eStructure['siret'] === NULL) ? NULL : $this->formatSiret($eStructure['siret']));
			}

			// La ligne suit le formulaire comme les autres : **on peut rouvrir l'étape 1 sans
			// recharger**, en cliquant son nom dans la barre, et le champ TVA y vit alors que la
			// ligne est déjà rendue (point 268 du relecteur, reproduit à l'écran). Le geste était
			// le bouton « Retour » jusqu'au 12/09/2026 ; il a changé de forme, pas de nature —
			// c'est toujours un aller-retour client sur une ligne déjà écrite.
			if($step > OnboardingLib::STEP_STRUCTURE) {
				$h .= $line('hasVat', s("TVA"), match($hasVat) {
					TRUE => s("Redevable"),
					FALSE => s("Non redevable"),
					NULL => NULL,
				});
			}

			$h .= $line('legalCity', s("Commune"), ($eStructure['legalCity'] === NULL) ? NULL : encode($eStructure['legalCity']));
			$h .= $line('legalCategory', s("Forme juridique"), ($eStructure['legalCategory'] === NULL) ? NULL : \structure\StructureUi::getLegalCategories()[$eStructure['legalCategory']]);

			$h .= '</ul>';
		$h .= '</div>';

		return $h;

	}

	protected function getPreviewFinancialYear(\financialYear\FinancialYear $eFinancialYear, int $step): string {

		// Rien de vide dans le récapitulatif (R18, décidé le 2026-09-02 : « ne pas afficher les
		// trucs vides ») : chaque carte n'apparaît qu'à son étape, sans annonce grisée.
		if($eFinancialYear->empty()) {

			if($step < 2) {
				return '';
			}

			$texts = [
				'mode' => s("Tenue"),
				'taxSystem' => s("Régime"),
				'dates' => s("Dates"),
				'type' => s("Type"),
				'plan' => s("Plan de comptes"),
				'planAgricultural' => s("Agricole"),
				'planGeneral' => s("Général"),
				'calendarYear' => s("Année civile {value}", \Clock::year()),
				'title' => s("Votre exercice"),
				'titleCashReceipts' => s("Ce que vous avez choisi"),
			];

			// Masquée, pas grisée (décidé le 2026-09-02 : « on masque tant que c'est vide ») :
			// renderPreview() la dévoile à la première tuile cochée.
			return '<div class="preview-block hide" data-onboarding-preview-financial-year data-preview-texts="'.encode(json_encode($texts)).'"><h4>'.s("Votre exercice").'</h4><ul></ul></div>';

		}

		$isCashReceipts = $eFinancialYear->isCashReceipts();

		$mode = $isCashReceipts ? s("Livre des recettes") : s("Comptabilité complète");
		$title = $isCashReceipts ? s("Ce que vous avez choisi") : s("Votre exercice");
		$taxSystem = \financialYear\FinancialYearUi::p('taxSystem')->values[$eFinancialYear['taxSystem']];
		$type = match($eFinancialYear['accountingType']) {
			\financialYear\FinancialYear::CASH => s("Trésorerie"),
			\financialYear\FinancialYear::ACCRUAL => s("Engagement"),
		};

		$h = '<div class="preview-block">';
			$h .= '<h4><span class="ok">●</span> '.$title.'</h4>';
			$h .= '<ul>';
				// Au livre des recettes, la tenue de trésorerie va de soi : la nommer n'apprend rien
				$h .= '<li><span>'.encode($isCashReceipts ? $mode.' · '.$taxSystem : $mode.' · '.$taxSystem.' · '.$type).'</span><span>'.\util\DateUi::numeric($eFinancialYear['startDate']).' → '.\util\DateUi::numeric($eFinancialYear['endDate']).'</span></li>';
			$h .= '</ul>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le compte bancaire et le cahier de caisse naissent à leur premier geste, pas à la validation :
	 * la ligne dit lequel. Au livre des recettes, aucun numéro ne s'affiche, l'utilisateur n'en
	 * donne ni n'en voit aucun.
	 */
	protected function getPreviewMoney(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $step, string $bankAccountClass, string $cashAccountClass): string {

		if($step < 3) {
			return '';
		}

		$isCashReceipts = $eFinancialYear->isCashReceipts();

		$h = '<div class="preview-block">';
			$h .= '<h4>'.s("Votre argent").'</h4>';
			$h .= '<ul>';
				$h .= '<li><span>'.s("Compte bancaire").'</span><span>'.($isCashReceipts ? s("Créé à sa connexion ou à son relevé") : s("{value} · créé à sa connexion ou à son relevé", encode($bankAccountClass))).'</span></li>';
				if($eStructure['acceptCashRegister']) {
					$h .= '<li><span>'.s("Cahier de caisse").'</span><span>'.($isCashReceipts ? s("Créé à son ouverture") : s("{value} · créé à son ouverture", encode($cashAccountClass))).'</span></li>';
				}
			$h .= '</ul>';
		$h .= '</div>';

		return $h;

	}

}
?>
