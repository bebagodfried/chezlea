import { readFileSync } from 'fs';
import { join } from 'path';

const root = join(__dirname, '..');

function read(relative: string): string {
  return readFileSync(join(root, relative), 'utf8');
}

test('release network security keeps cleartext disabled and trusts local CAs', () => {
  const xml = read('android/app/src/main/res/xml/network_security_config.xml');

  expect(xml).toContain('cleartextTrafficPermitted="false"');
  expect(xml).toContain('<certificates src="system" />');
  expect(xml).toContain('<certificates src="user" />');
});

test('debug network security allows Metro over plain HTTP only in debug', () => {
  const xml = read('android/app/src/debug/res/xml/network_security_config.xml');

  expect(xml).toContain('cleartextTrafficPermitted="true"');
});

test('debug builds enable cleartext while the default release value stays strict', () => {
  const gradle = read('android/app/build.gradle');

  expect(gradle).toContain(
    'manifestPlaceholders = [usesCleartextTraffic: "true"]',
  );
  expect(gradle).toContain(
    'manifestPlaceholders = [usesCleartextTraffic: "false"]',
  );
});
