ALTER TABLE `sales`
  MODIFY `payment_method` ENUM('cash','bank','easypaisa','jazzcash','credit') DEFAULT 'cash';
