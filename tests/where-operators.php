<?php
/**
 * A where's ordinary operators on a Loop's posts and on a row: = != < > <= >= ~ *= and the empty test, the date fields,
 * and today. The private-field cases are in private-where.php.
 *
 * Run it on the test site, where the plugin is active (as private-where.php is):
 *   docker exec wp-test php /var/www/html/wp-content/plugins/marccent-content/tests/where-operators.php
 * Exits 0 when every check passes, 1 when one fails.
 */

// Command line only: a web request must not load WordPress and write posts.
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

require dirname( __DIR__, 4 ) . '/wp-load.php';

$failed = 0;
function mcc_check( string $label, bool $ok ): void {
	global $failed;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . PHP_EOL;
	if ( ! $ok ) {
		++$failed;
	}
}

// The Loop's posts for a where, of $ids only: the site's own posts are not part of the check.
function mcc_operator_list( string $where, array $ids ): array {
	$query = mcc_loop_query(
		array(
			'postType'       => 'post',
			'where'          => $where,
			'relation'       => '',
			'perPage'        => 50,
			'offset'         => 0,
			'order'          => 'asc',
			'orderBy'        => 'date',
			'excludeCurrent' => false,
			'terms'          => '',
			'taxonomy'       => '',
			'parent'         => '',
		),
		0,
		array()
	);
	$found = array_values( array_intersect( wp_list_pluck( $query->posts, 'ID' ), $ids ) );
	sort( $found );
	return $found;
}

// The Loop's posts for a where are the expected ones (in any order).
function mcc_operator_check( string $label, string $where, array $expected, array $ids ): void {
	sort( $expected );
	mcc_check( $label, mcc_operator_list( $where, $ids ) === $expected );
}

// --- A where's text: parsing ---------------------------------------------------------------------------------------
$parsed = mcc_where( 'price=10&price!=10&price<10&price>10&price<=10&price>=10&stage~home&stage*=sale&stage=' );
mcc_check(
	'parse: each operator is read, in order: = != < > <= >= ~ *= and the empty =',
	array_column( $parsed, 1 ) === array( '=', '!=', '<', '>', '<=', '>=', '~', '*=', '=' )
);
mcc_check( 'parse: the empty test keeps an empty value: stage= is stage, =, ""', mcc_where( 'stage=' ) === array( array( 'stage', '=', '' ) ) );
mcc_check( 'parse: a comma list is kept whole: stage=New,Scheduled', mcc_where( 'stage=New,Scheduled' ) === array( array( 'stage', '=', 'New,Scheduled' ) ) );
mcc_check( 'parse: the value keeps its case: stage=Home', mcc_where( 'stage=Home' ) === array( array( 'stage', '=', 'Home' ) ) );
mcc_check( 'parse: a test that does not parse is left out: "bad&stage=Home" keeps one test', count( mcc_where( 'bad&stage=Home' ) ) === 1 );
mcc_check( 'parse: a value that only starts with today is not replaced: due=todayish', mcc_where( 'due=todayish' ) === array( array( 'due', '=', 'todayish' ) ) );

// today is the site's date, in any case, and is a date string the date fields compare as.
$today     = current_time( 'Y-m-d' );
$yesterday = ( new DateTimeImmutable( $today ) )->modify( '-1 day' )->format( 'Y-m-d' );
$tomorrow  = ( new DateTimeImmutable( $today ) )->modify( '+1 day' )->format( 'Y-m-d' );
mcc_check( 'today: due=today becomes the site date', mcc_where( 'due=today' ) === array( array( 'due', '=', $today ) ) );
mcc_check( 'today: due<TODAY becomes the site date (any case)', mcc_where( 'due<TODAY' ) === array( array( 'due', '<', $today ) ) );
mcc_check( 'today: due>=today is the operator with the date', mcc_where( 'due>=today' ) === array( array( 'due', '>=', $today ) ) );

// --- A row: the operators on values, the list, text and dates ------------------------------------------------------
$row = array(
	'stage' => 'Home',
	'tags'  => 'home,sale',
	'price' => '20',
	'due'   => '2026-12-13',
);
$pass = fn( array $test, array $row = array() ): bool => mcc_where_row( $row, array( $test ) );

mcc_check( '=: a value in the list passes: stage=Home,Sale', $pass( array( 'stage', '=', 'Home,Sale' ), $row ) );
mcc_check( '=: a value not in the list fails: stage=Sale', ! $pass( array( 'stage', '=', 'Sale' ), $row ) );
mcc_check( '!=: a value not in the list passes: stage!=Sale', $pass( array( 'stage', '!=', 'Sale' ), $row ) );
mcc_check( '!=: a value in the list fails: stage!=Home,Sale', ! $pass( array( 'stage', '!=', 'Home,Sale' ), $row ) );
mcc_check( '~: a whole item of the list passes: tags~sale', $pass( array( 'tags', '~', 'sale' ), $row ) );
mcc_check( '~: part of an item fails: tags~sa', ! $pass( array( 'tags', '~', 'sa' ), $row ) );
mcc_check( '*=: contains the text, any case: stage*=OME', $pass( array( 'stage', '*=', 'OME' ), $row ) );
mcc_check( '*=: text not in the value fails: stage*=xyz', ! $pass( array( 'stage', '*=', 'xyz' ), $row ) );

mcc_check( 'number <: 20 is less than 100', $pass( array( 'price', '<', '100' ), $row ) );
mcc_check( 'number <: 20 is not less than 20', ! $pass( array( 'price', '<', '20' ), $row ) );
mcc_check( 'number <=: 20 is at most 20', $pass( array( 'price', '<=', '20' ), $row ) );
mcc_check( 'number >: 20 is more than 19', $pass( array( 'price', '>', '19' ), $row ) );
mcc_check( 'number >: 20 is not more than 20', ! $pass( array( 'price', '>', '20' ), $row ) );
mcc_check( 'number >=: 20 is at least 20', $pass( array( 'price', '>=', '20' ), $row ) );
mcc_check( 'number is compared as a number, not text: 20 > 9', $pass( array( 'price', '>', '9' ), $row ) );

mcc_check( 'text <: Home is before Zebra', $pass( array( 'stage', '<', 'Zebra' ), $row ) );
mcc_check( 'text >: Home is not after Zebra', ! $pass( array( 'stage', '>', 'Zebra' ), $row ) );

mcc_check( 'date <: 2026-12-13 is before 2026-12-14', $pass( array( 'due', '<', '2026-12-14' ), $row ) );
mcc_check( 'date >: 2026-12-13 is not after 2026-12-13', ! $pass( array( 'due', '>', '2026-12-13' ), $row ) );
mcc_check( 'date >=: 2026-12-13 is on or after 2026-12-13', $pass( array( 'due', '>=', '2026-12-13' ), $row ) );
mcc_check( 'date <=: 2026-12-13 is not on or before 2026-12-12', ! $pass( array( 'due', '<=', '2026-12-12' ), $row ) );
mcc_check( 'date =: 2026-12-13 equals 2026-12-13', $pass( array( 'due', '=', '2026-12-13' ), $row ) );
mcc_check( 'date across a year: 2026-12-13 is before 2027-01-01', $pass( array( 'due', '<', '2027-01-01' ), $row ) );

mcc_check( 'empty: a missing value is = "" (the empty test passes)', $pass( array( 'nothing', '=', '' ), $row ) );
mcc_check( 'empty: a value is not = "" (the empty test fails)', ! $pass( array( 'stage', '=', '' ), $row ) );
mcc_check( 'empty: a value is != "" (not empty)', $pass( array( 'stage', '!=', '' ), $row ) );
mcc_check( 'empty: a missing number is not < 100 (an empty value is never compared)', ! $pass( array( 'nothing', '<', '100' ), $row ) );
mcc_check( 'empty: a missing number is != 20', $pass( array( 'nothing', '!=', '20' ), $row ) );

mcc_check( 'today on a row: a due of the site date passes due=today', mcc_where_row( array( 'due' => $today ), mcc_where( 'due=today' ) ) );
mcc_check( 'today on a row: yesterday fails due=today', ! mcc_where_row( array( 'due' => $yesterday ), mcc_where( 'due=today' ) ) );
mcc_check( 'today on a row: yesterday passes due<today', mcc_where_row( array( 'due' => $yesterday ), mcc_where( 'due<today' ) ) );
mcc_check( 'today on a row: tomorrow passes due>today', mcc_where_row( array( 'due' => $tomorrow ), mcc_where( 'due>today' ) ) );

// --- A Loop's posts: the operators, the empty test, dates and today on the stored fields ---------------------------
$GLOBALS['mcc_cache']['fields'] = array(
	'post' => array(
		'stage' => array( 'type' => 'text' ),
		'price' => array( 'type' => 'number' ),
		'due'   => array( 'type' => 'date' ),
	),
);

// One post a row each: one (Home, 10, today), two (Sale, 20, yesterday), three (Home sale, 30, tomorrow), four (Home,
// no price, no date), five (no stage, no price, no date), six (a blank stage, no price, no date).
$ids = array();
$make_post = function ( string $title, array $meta ) use ( &$ids ): int {
	$id = wp_insert_post(
		array(
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_type'   => 'post',
		)
	);
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	$ids[] = $id;
	return $id;
};
$one   = $make_post( 'Operator test one', array( 'stage' => 'Home', 'price' => 10, 'due' => $today ) );
$two   = $make_post( 'Operator test two', array( 'stage' => 'Sale', 'price' => 20, 'due' => $yesterday ) );
$three = $make_post( 'Operator test three', array( 'stage' => 'Home sale', 'price' => 30, 'due' => $tomorrow ) );
$four  = $make_post( 'Operator test four', array( 'stage' => 'Home' ) );
$five  = $make_post( 'Operator test five', array() );
$six   = $make_post( 'Operator test six', array( 'stage' => '' ) );

// Text: = and != on a value, ~ on a whole item of a comma list, *= as contains (any case), and the empty test.
mcc_operator_check( 'post =: stage=Home lists one and four', 'stage=Home', array( $one, $four ), $ids );
mcc_operator_check( 'post =: stage=Home,Sale lists one, two and four', 'stage=Home,Sale', array( $one, $two, $four ), $ids );
mcc_operator_check( 'post !=: stage!=Home lists two, three, five and six (a post with no stage is not Home)', 'stage!=Home', array( $two, $three, $five, $six ), $ids );
mcc_operator_check( 'post ~: stage~Home lists one and four (Home sale is one item, not Home)', 'stage~Home', array( $one, $four ), $ids );
mcc_operator_check( 'post *=: stage*=SALE lists two and three, any case', 'stage*=SALE', array( $two, $three ), $ids );
mcc_operator_check( 'post empty: stage= lists five and six (no stage, or a blank one)', 'stage=', array( $five, $six ), $ids );
mcc_operator_check( 'post empty: stage!= lists one, two, three and four (a stage is set)', 'stage!=', array( $one, $two, $three, $four ), $ids );

// Numbers: each operator compares as a number (9 is less than 10, not after it as text does).
mcc_operator_check( 'post number =: price=10,30 lists one and three', 'price=10,30', array( $one, $three ), $ids );
mcc_operator_check( 'post number !=: price!=10 lists two, three, four, five and six (no price is not 10)', 'price!=10', array( $two, $three, $four, $five, $six ), $ids );
mcc_operator_check( 'post number <: price<20 lists one', 'price<20', array( $one ), $ids );
mcc_operator_check( 'post number <=: price<=20 lists one and two', 'price<=20', array( $one, $two ), $ids );
mcc_operator_check( 'post number >: price>9 lists one, two and three (as numbers)', 'price>9', array( $one, $two, $three ), $ids );
mcc_operator_check( 'post number >: price>10 lists two and three', 'price>10', array( $two, $three ), $ids );
mcc_operator_check( 'post number >=: price>=20 lists two and three', 'price>=20', array( $two, $three ), $ids );

// Dates: the date field compares as a date, and today is the site's date.
mcc_operator_check( 'post date =: due=today lists one', 'due=today', array( $one ), $ids );
mcc_operator_check( 'post date =: due=<the date written out> lists one too', 'due=' . $today, array( $one ), $ids );
mcc_operator_check( 'post date <: due<today lists two (yesterday)', 'due<today', array( $two ), $ids );
mcc_operator_check( 'post date >: due>today lists three (tomorrow)', 'due>today', array( $three ), $ids );
mcc_operator_check( 'post date <=: due<=today lists one and two', 'due<=today', array( $one, $two ), $ids );
mcc_operator_check( 'post date >=: due>=TODAY lists one and three', 'due>=TODAY', array( $one, $three ), $ids );
mcc_operator_check( 'post date !=: due!=today lists two, three, four, five and six (no date is not today)', 'due!=today', array( $two, $three, $four, $five, $six ), $ids );

// Two tests together: both must pass.
mcc_operator_check( 'post both: stage=Home&due=today lists one', 'stage=Home&due=today', array( $one ), $ids );
mcc_operator_check( 'post both: stage!=Home&price>10 lists two and three', 'stage!=Home&price>10', array( $two, $three ), $ids );
mcc_operator_check( 'post both: stage=Home&price<20 lists one', 'stage=Home&price<20', array( $one ), $ids );

// Clean up what the test made.
foreach ( $ids as $id ) {
	wp_delete_post( $id, true );
}
unset( $GLOBALS['mcc_cache']['fields'] );

echo $failed ? "\n$failed check(s) failed\n" : "\nAll checks passed\n";
exit( $failed ? 1 : 0 );
