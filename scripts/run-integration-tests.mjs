import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { basename, dirname, join } from 'node:path';

const require = createRequire( import.meta.url );
const wpEnvCli = join( dirname( require.resolve( '@wordpress/env/package.json' ) ), 'bin', 'wp-env' );
const pluginDirectory = `wp-content/plugins/${ basename( process.cwd() ) }`;

const result = spawnSync(
	process.execPath,
	[
		wpEnvCli,
		'run',
		'tests-cli',
		`--env-cwd=${ pluginDirectory }`,
		'vendor/bin/phpunit',
		'-c',
		'phpunit.integration.xml',
	],
	{ stdio: 'inherit' },
);

if ( result.error ) {
	throw result.error;
}

process.exitCode = result.status ?? 1;
