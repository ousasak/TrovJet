"use client";

import { useEffect } from "react";
import { useLocale } from "@/hooks";

export function HtmlLang() {
  const locale = useLocale();
  useEffect(() => {
    document.documentElement.lang = locale === "km" ? "km" : "en";
  }, [locale]);
  return null;
}
