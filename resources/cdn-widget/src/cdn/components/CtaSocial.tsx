import type React from "react";
import type { WidgetConfig } from "../types/widget.types";

interface CtaSocialProps {
  config: WidgetConfig;
}
export const CtaSocial: React.FC<CtaSocialProps> = ({ config }) => {
  if (config.zalo && config.messenger) {
    return (
      <div className="ai-cta">
        <div className="ai-cta-zalo-messenger">
          <p>Nói truyện với em qua</p>
          <a href={config.zalo} target="_blank" rel="noopener noreferrer">
            Zalo
          </a>
          <p>hoặc</p>
          <a href={config.messenger} target="_blank" rel="noopener noreferrer">
            Messenger
          </a>
          đều được
        </div>
      </div>
    );
  } else {
    return (
      <div className="ai-cta">
        <div className="ai-cta-zalo-messenger">
          <p>Nói truyện với em qua</p>
          <a
            href={config.messenger || config.zalo}
            target="_blank"
            rel="noopener noreferrer"
          >
            {config.messenger ? "Messenger" : "Zalo"}
          </a>
        </div>
      </div>
    );
  }
};
