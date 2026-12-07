<?php

declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI writes to STDERR.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI diagnostics contain validated integers.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- CLI variables do not enter WordPress globals.

$report_path = $argv[1] ?? '';

if ( $report_path === '' || ! is_file( $report_path ) ) {
	fwrite( STDERR, "Clover coverage report is missing.\n" );
	exit( 1 );
}

$previous_libxml_setting = libxml_use_internal_errors( true );
$report = new DOMDocument();
$loaded = $report->load( $report_path, LIBXML_NONET );
libxml_clear_errors();
libxml_use_internal_errors( $previous_libxml_setting );

if ( ! $loaded ) {
	fwrite( STDERR, "Clover coverage report is invalid.\n" );
	exit( 1 );
}

$metrics = ( new DOMXPath( $report ) )->query( '/coverage/project/metrics' );

if ( $metrics === false || $metrics->length !== 1 ) {
	fwrite( STDERR, "Clover coverage metrics are missing.\n" );
	exit( 1 );
}

$summary = $metrics->item( 0 );

if ( ! $summary instanceof DOMElement ) {
	fwrite( STDERR, "Clover coverage metrics are invalid.\n" );
	exit( 1 );
}

$total_lines = filter_var( $summary->getAttribute( 'statements' ), FILTER_VALIDATE_INT );
$covered_lines = filter_var( $summary->getAttribute( 'coveredstatements' ), FILTER_VALIDATE_INT );

if (
	! is_int( $total_lines ) || $total_lines < 1 ||
	! is_int( $covered_lines ) || $covered_lines < 0 || $covered_lines > $total_lines
) {
	fwrite( STDERR, "Clover coverage metrics are invalid.\n" );
	exit( 1 );
}

if ( $covered_lines !== $total_lines ) {
	fwrite(
		STDERR,
		sprintf(
			"Line coverage: %d/%d; %d lines uncovered. Required: 100%%.\n",
			$covered_lines,
			$total_lines,
			$total_lines - $covered_lines,
		),
	);
	exit( 1 );
}

printf( "Line coverage: %d/%d (100%%).\n", $covered_lines, $total_lines );

// phpcs:enable
