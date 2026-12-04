"use client";

import { useEffect, useState } from "react";

export function Clock() {
  const [value, setValue] = useState("");

  useEffect(() => {
    const update = () => setValue(new Date().toLocaleTimeString("fr-FR"));
    update();
    const id = window.setInterval(update, 1000);
    return () => window.clearInterval(id);
  }, []);

  return <span className="text-sm tabular-nums text-gray-700">{value}</span>;
}
