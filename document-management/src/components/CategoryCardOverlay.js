// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";

export default function CategoryCardOverlay({ category }) {
  const [isMobile, setIsMobile] = useState(false);

  useEffect(() => {
    const checkMobile = () => setIsMobile(window.innerWidth < 768);
    checkMobile();
    window.addEventListener("resize", checkMobile);
    return () => window.removeEventListener("resize", checkMobile);
  }, []);

  if (isMobile) {
    return (
      <div className="bg-white px-3 py-2 rounded shadow-lg border border-cyan-200 text-sm font-semibold text-gray-800 flex items-center gap-2">
        <span className="truncate max-w-[200px]">{category.title}</span>
        <span className="text-xs text-gray-400 font-normal">
          ({category.links.length})
        </span>
      </div>
    );
  }

  return (
    <div className="bg-white rounded-lg border border-blue-200 shadow-xl overflow-hidden w-[280px] opacity-95 rotate-[1.5deg]">
      <div className="flex items-center justify-between px-4 py-3 bg-gray-50 border-b border-gray-200">
        <h3 className="font-semibold text-gray-800 text-sm truncate">
          {category.title}
        </h3>
      </div>
      <div className="p-2">
        {category.links.slice(0, 4).map((link) => (
          <div key={link.id} className="px-3 py-1.5 text-sm text-blue-600 underline truncate">
            {link.title}
          </div>
        ))}
        {category.links.length > 4 && (
          <div className="px-3 py-1 text-xs text-gray-400">
            +{category.links.length - 4} more
          </div>
        )}
        {category.links.length === 0 && (
          <p className="text-xs text-gray-400 text-center py-2">No links</p>
        )}
      </div>
    </div>
  );
}
