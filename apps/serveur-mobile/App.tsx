/**
 * Chez Léa — Espace serveur
 * React Native (Android) client that talks directly to the Laravel API.
 *
 * @format
 */

import React, { useEffect } from 'react';
import { StatusBar } from 'react-native';
import { NavigationContainer } from '@react-navigation/native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider, useAuth } from './src/auth/AuthProvider';
import { RootNavigator } from './src/navigation/RootNavigator';
import { markPerf } from './src/perf';

function StatusBarForSession() {
  const { state } = useAuth();
  const darkBackground = state.status === 'active';
  return (
    <StatusBar
      barStyle={darkBackground ? 'light-content' : 'dark-content'}
    />
  );
}

function App() {
  useEffect(() => {
    markPerf('app.mount');
  }, []);

  return (
    <SafeAreaProvider>
      <AuthProvider>
        <StatusBarForSession />
        <NavigationContainer>
          <RootNavigator />
        </NavigationContainer>
      </AuthProvider>
    </SafeAreaProvider>
  );
}

export default App;
