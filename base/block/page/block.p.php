<?php
/**
 * Les gestes de l'éditeur des blocs. Chaque réponse ne renvoie que ce qu'elle touche : le bloc
 * refermé, le voisin déplacé, et le plan de la colonne de droite (`block.v.php`).
 *
 * Un bloc n'a pas de droits à lui : ce sont ceux de l'objet qui le porte, que la page relit ici
 * (`eOwner`) et que l'usage juge (`<package>\BlockOwnerLib`).
 *
 * Ouvrir un bloc ne passe pas par le serveur : chaque bloc lu porte son formulaire
 * (`BlockUi::getItem()`), que le script sort à la place du rendu. Tout bloc rendu ici passe donc par
 * `BlockLib::fillEditor()`.
 */

/**
 * Un autre bloc désigné par le geste (celui après ou avant lequel on ajoute) n'est admis que s'il
 * appartient au même objet : les droits ont été jugés sur cet objet-là seulement.
 */
$getSibling = function(\block\Block $eBlock, ?int $id): \block\Block {

	if($id === NULL) {
		return new \block\Block();
	}

	$eBlockSibling = \block\BlockLib::getById($id);

	if(
		$eBlockSibling->empty() or
		$eBlockSibling['owner'] !== $eBlock['owner'] or
		$eBlockSibling['reference'] !== $eBlock['reference']
	) {
		throw new NotExpectedAction('Block #'.$id);
	}

	return $eBlockSibling;

};

/**
 * Les types que l'objet du bloc propose au premier niveau, jugés sur l'objet relu par la page
 * (`eOwner`), et lus une fois par geste pour tous les blocs que la réponse rend.
 */
$getTypes = fn(\block\Block $eBlock): array => \block\BlockSetting::resolve($eBlock['owner'], 'BlockOwnerLib')::getTypesByOwner($eBlock['owner'], $eBlock['eOwner']);

/**
 * Le parent d'un enfant touché, relu avec tous ses enfants et prêt à se rendre dans l'éditeur, ou un
 * bloc vide pour un bloc de premier niveau et pour un parent que le geste a retiré.
 */
$getComposite = function(\block\Block $eBlockParent, \Collection $cBlock): \block\Block {

	if($eBlockParent->empty()) {
		return new \block\Block();
	}

	// Le parent se rend à sa place dans l'arbre, rempli une fois (`$getTree`) : sa forme et celle de ses
	// enfants dépendent de ses propres parents (un volet dans un Accordéon, un bloc dans une Section).
	return \block\BlockLib::findInTree($cBlock, $eBlockParent['id']);

};

/**
 * L'arbre de l'objet du bloc, prêt à se rendre dans l'éditeur et dans son plan.
 */
$getTree = function(\block\Block $eBlock) use($getTypes): \Collection {

	$types = $getTypes($eBlock);

	$cBlock = \block\BlockLib::getByOwnerAndReference($eBlock['owner'], $eBlock['reference']);

	foreach($cBlock as $eBlockTop) {
		\block\BlockLib::fillEditor($eBlockTop, $types);
	}

	return $cBlock;

};

/**
 * Un bloc ne naît que d'un bloc à écrire (`draft`), à son premier enregistrement, avec ce qui y est
 * écrit. Celui du « + » poste son type et le bloc qui le précède dans la page (`after`), ou, posé par
 * le « + » de tête, celui qui le suit (`before`). Son parent est celui du voisin : une étape ajoutée
 * sous une étape est sa sœur. Le type ne construit ce que le type écrit que s'il est admis à cette
 * place (`BlockLib::getPropertiesCreateByType()`), que l'API juge de la même façon.
 *
 * Sans voisin, c'est le premier bloc d'un objet, choisi parmi les tuiles (`BlockUi::getStart()`), ou
 * un bloc choisi au « / » dans une liste que la coupe vient de vider : il se range en dernier. Le type
 * se poste toujours : sans lui, `build()` refuse le bloc (`Block::type.check`).
 */
new \block\BlockPage(
	propertiesCreate: function(\block\Block $eBlock) {

		if($eBlock['type'] !== NULL) {
			return \block\BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::getPropertiesCreate($eBlock['type']);
		}

		return \block\BlockLib::getPropertiesCreateByType($eBlock, POST('type'));

	},
	propertiesUpdate: fn(\block\Block $eBlock) => \block\BlockSetting::resolve($eBlock['type'], 'BlockTypeLib')::getProperties($eBlock['type'])
)
	->getCreateElement(function($data) use($getSibling) {

		$owner = INPUT('owner');

		if(\block\BlockLib::isOwner($owner) === FALSE) {
			throw new NotExpectedAction('Owner');
		}

		if(POST('draft', 'bool') === FALSE) {
			throw new NotExpectedAction('Draft');
		}

		$reference = INPUT('reference', 'int');

		$eBlock = new \block\Block([
			'owner' => $owner,
			'reference' => $reference,
			'type' => NULL,
			'eOwner' => \block\BlockSetting::resolve($owner, 'BlockOwnerLib')::getOwner($owner, $reference),
		]);

		// Deux places pour un même bloc se contredisent.
		if(
			INPUT('after', '?int') !== NULL and
			INPUT('before', '?int') !== NULL
		) {
			throw new NotExpectedAction('After and before');
		}

		$eBlock['eBlockAfter'] = $getSibling($eBlock, INPUT('after', '?int'));
		$eBlock['eBlockBefore'] = $getSibling($eBlock, INPUT('before', '?int'));

		$eBlockSibling = $eBlock['eBlockAfter']->notEmpty() ? $eBlock['eBlockAfter'] : $eBlock['eBlockBefore'];

		if(
			$eBlockSibling->notEmpty() and
			$eBlockSibling['parent']->notEmpty()
		) {
			$eBlock['parent'] = \block\BlockLib::getById($eBlockSibling['parent']['id']);
		} else if(INPUT('parent', '?int') !== NULL) {

			// Le corps vide d'un conteneur nomme son parent, faute de voisin : jamais avec un voisin, qui
			// le désigne déjà, et seulement un conteneur du même objet qui porte un corps.
			if($eBlockSibling->notEmpty()) {
				throw new NotExpectedAction('Parent and sibling');
			}

			$eBlock['parent'] = $getSibling($eBlock, INPUT('parent', '?int'));

			if(\block\BlockSetting::resolve($eBlock['parent']['type'], 'BlockTypeLib')::getChildrenScope($eBlock['parent']['type']) === NULL) {
				throw new NotExpectedAction('Parent without body');
			}

		} else {
			$eBlock['parent'] = new \block\Block();
		}

		return $eBlock;

	})
	/**
	 * Le refus d'un titre vide lit le type du parent : il nomme l'enfant d'après lui (une étape, un
	 * volet, un chiffre) et reconnaît le nom d'un onglet (`Block::isTabName()`). Le parent est donc
	 * posé entier ici sur tout bloc lu par son id, comme `getCreateElement()` le pose sur celui qui
	 * naît.
	 */
	->applyElement(function($data, \block\Block $eBlock) {

		$ownerLib = \block\BlockSetting::resolve($eBlock['owner'], 'BlockOwnerLib');

		$eBlock['eOwner'] = $ownerLib::getOwner($eBlock['owner'], $eBlock['reference']);
		$eBlock['parent'] = \block\BlockLib::getParent($eBlock);

	})
	/**
	 * Un bloc de premier niveau se rend seul et range sa ligne dans le plan. Un enfant se rend dans son
	 * parent, relu avec tous ses enfants : ses voisins en décident la forme (le numéro d'une étape,
	 * l'onglet choisi).
	 */
	->doCreate(function($data) use($getComposite, $getTree) {

		$data->cBlock = $getTree($data->e);
		$data->eBlockParent = $getComposite($data->e['parent'], $data->cBlock);

		throw new ViewAction($data);

	})
	/**
	 * Refermer un bloc modifié (`close`) l'enregistre et le rend lu, avec un formulaire neuf : celui
	 * que la page portait date d'avant ce qu'on vient d'écrire. Relu en base, le bloc rendu est
	 * celui que montrera un rechargement. Un enfant est pris dans son parent relu en entier : ses
	 * gestes dépendent de sa fratrie (le rang pour les flèches, le compte pour la copie).
	 *
	 * Un parent n'a pas de formulaire : le seul champ qu'il écrit, le repère des étapes, s'enregistre
	 * dès qu'on le choisit dans sa barre, toujours avec `close`, pour que la liste se rende aussitôt
	 * avec sa nouvelle marque.
	 *
	 * Les frères qui viennent de perdre la variante unique du bloc (`cBlockReset`, la meilleure
	 * réponse) sont pris dans leur parent relu, refermé ou non, pour que l'écran ne garde pas deux
	 * marques.
	 */
	->doUpdate(function($data) use($getTypes, $getComposite, $getTree) {

		$types = $getTypes($data->e);

		$data->close = POST('close', 'bool');
		$data->cBlockReset = new \Collection();

		if(
			$data->close or
			$data->e['cBlockReset']->notEmpty()
		) {
			$data->cBlock = $getTree($data->e);
			$eBlockParent = $getComposite($data->e['parent'], $data->cBlock);
		} else {
			$data->cBlock = new \Collection();
			$eBlockParent = new \block\Block();
		}

		if($data->close) {

			if($eBlockParent->empty()) {
				$data->eBlockClosed = \block\BlockLib::getWithChildren($data->e['id']);
				\block\BlockLib::fillEditor($data->eBlockClosed, $types);
			} else {
				$data->eBlockClosed = $eBlockParent['cBlock'][$data->e['id']];
			}

		}

		if($data->e['cBlockReset']->notEmpty()) {
			$data->cBlockReset = $eBlockParent['cBlock']->find(fn(\block\Block $eBlockChild) => $data->e['cBlockReset']->offsetExists($eBlockChild['id']));
		}

		throw new ViewAction($data);

	})
	/**
	 * Un enfant se déplace, se copie ou se retire dans son parent, que la réponse rend de nouveau en
	 * entier : les numéros des étapes et les têtes des onglets suivent l'ordre de toute la fratrie.
	 */
	->write('doIncrementPosition', function($data) use($getComposite, $getTree) {

		$increment = POST('increment', 'int');
		$position = $data->e['position'];

		$fw = new FailWatch();

		\block\BlockLib::incrementPosition($data->e, $increment);

		$fw->validate();

		$data->cBlock = $getTree($data->e);
		$data->eBlockParent = $getComposite($data->e['parent'], $data->cBlock);

		if($data->eBlockParent->notEmpty()) {
			throw new ViewAction($data);
		}

		$data->eBlockNeighbour = $data->cBlock->find(fn(\block\Block $eBlock) => (
			$eBlock['position'] === $position and
			$eBlock['id'] !== $data->e['id']
		))->first() ?? new \block\Block();
		$data->increment = $increment;

		throw new ViewAction($data);

	})
	->write('doDuplicate', function($data) use($getComposite, $getTree) {

		$fw = new FailWatch();

		$eBlockCopy = \block\BlockLib::duplicate($data->e);

		$fw->validate();

		$data->cBlock = $getTree($data->e);
		$data->eBlockParent = $getComposite($data->e['parent'], $data->cBlock);

		if($data->eBlockParent->notEmpty()) {
			throw new ViewAction($data);
		}

		$data->eBlockCopy = \block\BlockLib::findInTree($data->cBlock, $eBlockCopy['id']);

		throw new ViewAction($data);

	})
	/**
	 * « Déplacer vers » : le bloc quitte sa place pour la fin du corps d'un conteneur de l'objet, ou le
	 * premier niveau, à la suite de son ancêtre de premier niveau. `BlockLib::move()` juge la place sous le
	 * verrou de l'objet. La liste et le plan se rendent en entier : deux places ont changé.
	 */
	->write('doMove', function($data) use($getTypes, $getSibling, $getTree) {

		$types = $getTypes($data->e);

		$fw = new FailWatch();

		\block\BlockLib::move($data->e, $getSibling($data->e, POST('parent', '?int')), $types);

		$fw->validate();

		$data->cBlock = $getTree($data->e);

		throw new ViewAction($data);

	})
	/**
	 * Le retrait de la dernière étape emporte son parent (`BlockLib::delete()`) : relu vide, le parent
	 * quitte la page comme un bloc de premier niveau.
	 */
	->doDelete(function($data) use($getComposite, $getTree) {

		$data->cBlock = $getTree($data->e);
		$data->eBlockParent = $getComposite($data->e['parent'], $data->cBlock);
		$data->e['placed'] = \block\BlockLib::isPlaced($data->e);

		throw new ViewAction($data);

	})
	/**
	 * Le « / » coupe un texte de premier niveau à l'endroit où il a été tapé : le texte d'avant reste
	 * dans le bloc, celui d'après devient un texte sous lui (`BlockLib::split()`). Le bloc choisi dans
	 * la liste n'est pas écrit ici : il attend dans la page la réponse, qui lui donne ses voisins, et
	 * naît par `doCreate` à son premier enregistrement comme celui du « + ». Refermé vide avant, il
	 * ne laisse rien.
	 *
	 * Son type est pourtant jugé ici, sur un bloc qu'on n'écrit pas, comme `doCreate` le jugera à la
	 * même place : un type refusé ne coupe rien, et l'éditeur retrouve son texte.
	 */
	->write('doSplit', function($data) use($getTypes, $getTree) {

		if(
			$data->e['type'] !== \block\BlockTypeLib::TEXT or
			$data->e['parent']->notEmpty()
		) {
			throw new NotExpectedAction('Split');
		}

		$types = $getTypes($data->e);

		$fw = new FailWatch();

		new \block\Block([
			'owner' => $data->e['owner'],
			'reference' => $data->e['reference'],
			'parent' => new \block\Block(),
			'eOwner' => $data->e['eOwner'],
		])->build(['type'], $_POST);

		$data->e->build(['content'], $_POST);

		$eBlockRest = new \block\Block([
			'owner' => $data->e['owner'],
			'reference' => $data->e['reference'],
			'type' => \block\BlockTypeLib::TEXT,
			'eOwner' => $data->e['eOwner'],
		]);

		$eBlockRest->build(['content'], ['content' => POST('rest')]);

		$fw->validate();

		$fw = new FailWatch();

		$split = \block\BlockLib::split($data->e, $eBlockRest);

		$fw->validate();

		if($split) {
			$data->eBlockSplit = \block\BlockLib::getWithChildren($data->e['id']);
			\block\BlockLib::fillEditor($data->eBlockSplit, $types);
		} else {
			$data->eBlockSplit = new \block\Block();
		}

		if($eBlockRest->exists()) {
			$data->eBlockRest = \block\BlockLib::getWithChildren($eBlockRest['id']);
			\block\BlockLib::fillEditor($data->eBlockRest, $types);
		} else {
			$data->eBlockRest = new \block\Block();
		}

		$data->cBlock = $getTree($data->e);

		throw new ViewAction($data);

	});

/**
 * L'ordre de l'objet depuis le plan, corps des conteneurs compris : l'arbre `[id, parent]` dans l'ordre
 * de l'écran, pour l'objet posté, jugé en entier par `BlockLib::updateTree()`. Les droits se jugent sur
 * l'objet, comme pour un bloc, faute de bloc désigné. La réponse ne rend que les fratries qui ont changé.
 */
new Page()
	->post('doUpdatePositions', function($data) use($getTypes, $getTree) {

		$owner = POST('owner');

		if(\block\BlockLib::isOwner($owner) === FALSE) {
			throw new NotExpectedAction('Owner');
		}

		$reference = POST('reference', 'int');

		new \block\Block([
			'owner' => $owner,
			'reference' => $reference,
			'eOwner' => \block\BlockSetting::resolve($owner, 'BlockOwnerLib')::getOwner($owner, $reference),
		])->validate('canWrite', 'acceptWrite');

		$tree = json_decode(POST('tree'), TRUE);

		if(is_array($tree) === FALSE) {
			throw new NotExpectedAction('Tree');
		}

		$fw = new FailWatch();

		$eBlock = new \block\Block([
			'owner' => $owner,
			'reference' => $reference,
			'eOwner' => \block\BlockSetting::resolve($owner, 'BlockOwnerLib')::getOwner($owner, $reference),
		]);

		$data->changed = \block\BlockLib::updateTree($owner, $reference, $tree, $getTypes($eBlock));

		$fw->validate();

		$data->eBlock = $eBlock;
		$data->cBlock = $getTree($eBlock);

		// Les conteneurs dont les blocs ont changé de rang, pris dans l'arbre rempli ; le premier niveau
		// (0) se rend par la liste entière.
		$data->cBlockChanged = new \Collection();

		foreach($data->changed as $id) {
			if($id !== 0) {
				$data->cBlockChanged[$id] = \block\BlockLib::findInTree($data->cBlock, $id);
			}
		}

		throw new ViewAction($data);

	});
?>
