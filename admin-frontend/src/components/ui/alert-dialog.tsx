"use client";

import type { ReactNode } from "react";
import { Modal } from "./modal";

export function AlertDialog({
  open,
  onClose,
  title,
  subtitle,
  children,
}: {
  open: boolean;
  onClose: () => void;
  title: string;
  subtitle?: string;
  children: ReactNode;
}) {
  return (
    <Modal open={open} onClose={onClose} title={title} subtitle={subtitle} size="md">
      {children}
    </Modal>
  );
}
