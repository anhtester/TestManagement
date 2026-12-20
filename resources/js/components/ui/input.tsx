import * as React from "react"

import { cn } from "@/lib/utils"

/* Ô nhập theo UI Kit (.input): 16px, viền 1.5px, đổi màu đang chọn khi focus, aria-invalid viền đỏ */
function Input({ className, type, ...props }: React.ComponentProps<"input">) {
  return (
    <input
      type={type}
      data-slot="input"
      className={cn("input", className)}
      {...props}
    />
  )
}

export { Input }
