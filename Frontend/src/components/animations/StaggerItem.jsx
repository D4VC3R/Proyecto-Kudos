import React from 'react';
import {motion, useReducedMotion} from 'framer-motion';
import {staggerItemVariants} from '../../lib/animations';

const StaggerItem = ({
                       children,
                       className = '',
                       index = 0,
                       onClick
                     }) => {

  const reduce = useReducedMotion();

  return (
    <motion.div
      variants={staggerItemVariants}
      initial={reduce ? false : undefined}
      custom={index}
      className={className}
      onClick={onClick}
    >
      {children}
    </motion.div>
  );
}

export default StaggerItem;