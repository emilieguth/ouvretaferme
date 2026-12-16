<?php
namespace dev;

/**
 * `ModuleModel::getSql()` : une requête sait se dire en SQL, pour être citée à l'intérieur d'une
 * autre.
 *
 * Le cadriciel ne savait pas mettre une requête dans une requête : l'alias de table était écrit en
 * dur, donc deux niveaux se télescopaient. Faute de ce vocabulaire, le dépôt écrivait le SQL à la
 * main, ou lançait deux requêtes en faisant transiter une liste d'identifiants par PHP.
 *
 * Quatre choses se vérifient ici, et aucune n'est évidente à la lecture :
 *
 *  1. la requête citée porte un préfixe d'alias distinct, jointures comprises, sinon la corrélation
 *     désigne la mauvaise table sans que rien ne le signale ;
 *  2. elle vaut comme opérande d'un `IN` : rendue en `Sql` et déjà parenthésée, elle traverse la
 *     préparation d'une valeur sans être échappée. Sans cela le `SELECT` partait entre quotes comme
 *     une chaîne à comparer, le compte tombait à zéro, et rien ne levait ;
 *  3. `getSql()` **consomme** la requête, comme `getCollection()` ou `count()` : `Xxx::model()` rend
 *     un singleton, et une requête qui survivrait à sa lecture laisserait ses conditions au
 *     prochain appelant du même module ;
 *  4. citer une requête rend le même résultat que la lire puis la réinjecter en `IN`, ce qui est la
 *     forme que le dépôt écrit aujourd'hui. Les deux comptes sont pris dans la même passe : la base
 *     de dev est partagée, un écart entre deux instants ne prouverait rien.
 *
 * Lancement : dev/test package=dev file=SubQuery
 */
class SubQueryTest extends \Test {

	/**
	 * La structure sur laquelle les comptes sont pris. Elle borne les requêtes pour que le test
	 * reste rapide, et son identité n'a aucune importance : le test compare deux façons de compter
	 * la même chose, jamais un chiffre à une valeur attendue.
	 */
	private function structure(): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(['id'])
			->sort(['id' => SORT_ASC])
			->get();

		$this->assertTrue($eStructure->notEmpty(), "la base de dev porte au moins une structure");

		return $eStructure;

	}

	/**
	 * Le SQL rendu est celui de la requête posée, et il porte l'alias de citation.
	 */
	public function testSqlCarriesConditionsAndAlias(): void {

		$sql = (string)\selling\Customer::model()
			->select('id')
			->whereType(\selling\Customer::PRO)
			->getSql();

		$this->assertTrue(str_starts_with($sql, '(') and str_ends_with($sql, ')'), "le SQL est rendu parenthésé, pour valoir comme opérande : ".$sql);
		$this->assertTrue(str_contains($sql, 'sellingCustomer'), "le SQL nomme la table du module : ".$sql);
		$this->assertTrue(str_contains($sql, "AS `s1`"), "la table principale porte l'alias de citation : ".$sql);
		$this->assertTrue(str_contains($sql, "'pro'"), "la condition posée est dans le SQL : ".$sql);
		$this->assertFalse(str_contains($sql, "AS `m1`"), "aucune table ne garde l'alias de la requête englobante : ".$sql);

	}

	/**
	 * Le préfixe demandé vaut pour la table principale et pour ses jointures, qui se numérotent à
	 * partir de lui. Sans cela, une citation qui joint écraserait les alias de la requête du dessus.
	 */
	public function testAliasPrefixReachesJoins(): void {

		$sql = (string)\selling\Item::model()
			->select([new \Sql('t1.sale')])
			->join(\selling\Sale::model(), 't2.id = t1.sale')
			->getSql('t');

		$this->assertTrue(str_contains($sql, "AS `t1`"), "la table principale prend le préfixe demandé : ".$sql);
		$this->assertTrue(str_contains($sql, "AS `t2`"), "la jointure se numérote sur le même préfixe : ".$sql);

	}

	/**
	 * La lecture consomme la requête. Le contrôle passe par un compte et non par un second
	 * `getSql()`, parce qu'une requête vidée reste syntaxiquement valide et rendrait un SQL crédible.
	 *
	 * La condition porte sur le profil et non sur une structure : une base qui ne garde les ventes
	 * que d'une structure, comme celle de la copie publique, n'en a aucune qui borne le compte.
	 */
	public function testTheQueryIsConsumed(): void {

		$bounded = \selling\Sale::model()->whereProfile(\selling\Sale::SALE)->count();
		$all = \selling\Sale::model()->count();

		$this->assertTrue($all > $bounded, "la base porte des ventes d'un autre profil que la vente, sinon le contrôle ne sait rien distinguer");

		\selling\Sale::model()->whereProfile(\selling\Sale::SALE)->getSql();

		$this->assertEquals($all, \selling\Sale::model()->count(), "après getSql(), le modèle ne porte plus la condition de la requête citée");

	}

	/**
	 * Citer une requête rend ce que rend la forme en deux requêtes qu'elle remplace.
	 */
	public function testCitationMatchesTwoQueries(): void {

		$eStructure = $this->structure();

		$cited = \selling\Sale::model()
			->whereStructure($eStructure)
			->whereCustomer('IN', \selling\Customer::model()
				->select('id')
				->whereStructure($eStructure)
				->whereType(\selling\Customer::PRO)
				->getSql())
			->count();

		$concatenated = \selling\Sale::model()
			->whereStructure($eStructure)
			->where('customer IN '.\selling\Customer::model()
				->select('id')
				->whereStructure($eStructure)
				->whereType(\selling\Customer::PRO)
				->getSql())
			->count();

		$cCustomer = \selling\Customer::model()
			->select('id')
			->whereStructure($eStructure)
			->whereType(\selling\Customer::PRO)
			->getCollection();

		$twoQueries = \selling\Sale::model()
			->whereStructure($eStructure)
			->whereCustomer('IN', $cCustomer)
			->count();

		$this->assertEquals($twoQueries, $cited, "la citation passée en opérande compte comme la lecture puis la réinjection en IN");
		$this->assertEquals($twoQueries, $concatenated, "et la citation écrite dans la condition compte pareil");

	}

	/**
	 * `existsSql()` rend le test d'existence, et remplace la sélection posée : un `EXISTS` ne lit
	 * aucune colonne, et une sous-requête qui en rendrait plusieurs serait refusée par le moteur.
	 */
	public function testExistsSqlIgnoresTheSelection(): void {

		$eStructure = $this->structure();

		$sql = (string)\selling\Item::model()
			->select(['id', 'name', 'unit'])
			->where('s1.sale', new \Sql('m1.id'))
			->existsSql();

		$this->assertTrue(str_starts_with($sql, 'EXISTS ('), "le SQL est rendu en test d'existence : ".$sql);
		$this->assertTrue(str_contains($sql, 'SELECT 1'), "la sélection posée est remplacée par une constante : ".$sql);
		$this->assertFalse(str_contains($sql, '`name`'), "et les colonnes demandées n'y sont pas : ".$sql);

		$correlated = \selling\Sale::model()
			->whereStructure($eStructure)
			->where(\selling\Item::model()->where('s1.sale', new \Sql('m1.id'))->existsSql())
			->count();

		$cSale = \selling\Item::model()
			->select(['sale'])
			->whereStructure($eStructure)
			->group('sale')
			->getCollection();

		$counted = \selling\Sale::model()
			->whereStructure($eStructure)
			->whereId('IN', $cSale->getColumnCollection('sale'))
			->count();

		$this->assertEquals($counted, $correlated, "le test d'existence trouve les ventes que citent les lignes");

	}

	/**
	 * Une requête peut citer une requête du même module, à condition de partir d'un modèle neuf.
	 *
	 * `Xxx::model()` rend un singleton : la citation et la requête qui la cite seraient le même
	 * objet, et comme la lecture consomme la requête, la seconde partirait vidée de ses conditions.
	 * Le symptôme ne lève pas, il rend zéro — mesuré sur les dates de boutique, 0 au lieu de 1 288.
	 */
	public function testACitationOfTheSameModuleNeedsItsOwnModel(): void {

		$eStructure = $this->structure();

		$mine = new \selling\SaleModel()
			->select(['id'])
			->whereStructure($eStructure)
			->whereProfile(\selling\Sale::SALE)
			->getSql();

		$cited = \selling\Sale::model()
			->whereStructure($eStructure)
			->whereId('IN', $mine)
			->count();

		$direct = \selling\Sale::model()
			->whereStructure($eStructure)
			->whereProfile(\selling\Sale::SALE)
			->count();

		$this->assertTrue($direct > 0, "la structure retenue porte des ventes de ce profil");
		$this->assertEquals($direct, $cited, "citer le même module depuis un modèle neuf rend ce que rend la condition posée en direct");

	}

	/**
	 * Une citation corrélée désigne bien la ligne de la requête englobante : l'alias extérieur
	 * s'écrit en clair.
	 *
	 * Le témoin n'est pas une borne sur les données — « toutes les ventes ne portent pas de ligne »
	 * est vrai sur certaines structures et faux sur d'autres, et un contrôle qui en dépend échoue
	 * pour la mauvaise raison. C'est la même chose comptée autrement : les ventes que les lignes
	 * citent. Une corrélation qui ne s'évaluerait pas ligne à ligne rendrait tout ou rien, et
	 * l'égalité tomberait.
	 */
	public function testCorrelationFilters(): void {

		$eStructure = $this->structure();

		$citation = \selling\Item::model()
			->select([new \Sql('1')])
			->where('s1.sale', new \Sql('m1.id'))
			->getSql();

		$correlated = \selling\Sale::model()
			->whereStructure($eStructure)
			->where('EXISTS '.$citation)
			->count();

		$cSale = \selling\Item::model()
			->select(['sale'])
			->whereStructure($eStructure)
			->group('sale')
			->getCollection();

		$counted = \selling\Sale::model()
			->whereStructure($eStructure)
			->whereId('IN', $cSale->getColumnCollection('sale'))
			->count();

		$this->assertTrue($correlated > 0, "la corrélation trouve des ventes qui portent une ligne");
		$this->assertEquals($counted, $correlated, "et elle en trouve exactement autant que de ventes citées par une ligne");

	}

}
