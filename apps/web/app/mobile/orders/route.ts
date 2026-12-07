import { offlineApi } from "@/lib/offline-server";
export async function GET() {
  return offlineApi.list();
}
export async function POST(request: Request) {
  return offlineApi.submit(request);
}
