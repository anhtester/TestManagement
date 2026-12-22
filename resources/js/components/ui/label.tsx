import * as React from "react"

import { cn } from "@/lib/utils"

/*
 * Nhãn theo UI Kit (.label): 16px, đậm vừa, nằm sát trên ô. Dùng <label> thường, không dùng Radix Label:
 * bản đó chặn bôi đen khi bấm đúp và có select-none, nên không copy được chữ của nhãn (người dùng báo 22-12-2026).
 */
function Label({ className, ...props }: React.ComponentProps<"label">) {
  return (
    <label
      data-slot="label"
      className={cn(
        "label group-data-[disabled=true]:pointer-events-none group-data-[disabled=true]:opacity-50 peer-disabled:cursor-not-allowed peer-disabled:opacity-50",
        className
      )}
      {...props}
    />
  )
}

export { Label }
