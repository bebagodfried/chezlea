import type { NativeStackScreenProps } from '@react-navigation/native-stack';

export type RootStackParamList = {
  Login: undefined;
  Otp: { serverUrl: string; otpToken: string };
  Blocked: undefined;
  Orders: undefined;
  OrderDetail: { orderId: number };
  Catalog: { scope: string };
  Cart: undefined;
  Tables: { addTable?: boolean } | undefined;
  Printers: undefined;
  Account: undefined;
  Connection: undefined;
};

export type ScreenProps<Name extends keyof RootStackParamList> =
  NativeStackScreenProps<RootStackParamList, Name>;
