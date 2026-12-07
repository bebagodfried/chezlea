import { offlineApi } from "@/lib/offline-server";
export async function GET() {
  return offlineApi.bootstrap();
}
